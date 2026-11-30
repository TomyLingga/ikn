<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Exceptions\ApiException;
use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Requests\Admin\StoreOrderAttachmentRequest;
use App\Http\Resources\OrderResource;
use App\Models\Media;
use App\Models\Order;
use App\Models\OrderAttachment;
use App\Services\Commerce\OrderNotifier;
use App\Services\Media\MediaService;
use Illuminate\Support\Facades\DB;

/**
 * Lampiran order dari admin (ASUMSI A-74), modul `orders`: faktur pajak, surat jalan, dokumen lain yang perlu
 * diterima customer. Berkas di disk private; customer mengunduh lewat GET /files/{media} (MediaPolicy).
 * Boleh ditambahkan pada status apa pun yang sudah dibayar (paid … completed).
 *
 * kind signed_invoice (ASUMSI A-103): scan invoice bertanda tangan, paling banyak satu per order. Unggah ulang
 * menggantikan yang lama: baris dan berkas lama dihapus dalam transaksi yang sama (aturan hapus lampiran yang sama
 * dengan DELETE; jejaknya ada di audit log). Customer mendapat email + notifikasi dalam aplikasi.
 */
class OrderAttachmentController extends ApiController
{
    public function store(StoreOrderAttachmentRequest $request, Order $order, MediaService $mediaService, OrderNotifier $notifier)
    {
        if (! in_array($order->status, Order::PAID_STATUSES, true)) {
            throw ApiException::conflict('ATTACHMENT_NOT_ALLOWED', __('commerce.attachment_not_allowed'), ['status' => $order->status]);
        }

        $media = $mediaService->upload(
            $request->file('file'),
            'order-attachments',
            Media::DISK_PRIVATE,
            $request->user(),
            config('ikn.commerce.attachment_mimes'),
            (int) config('ikn.commerce.attachment_max_kb')
        );

        $data = $request->validated();
        $kind = $data['kind'] ?? OrderAttachment::KIND_GENERAL;
        $signed = $kind === OrderAttachment::KIND_SIGNED_INVOICE;

        [$attachment, $replaced] = DB::transaction(function () use ($order, $media, $data, $kind, $signed, $request, $mediaService) {
            $replaced = false;
            if ($signed) {
                // Kunci baris order: dua unggahan bersamaan tidak meninggalkan dua invoice bertanda tangan.
                Order::whereKey($order->id)->lockForUpdate()->first();
                foreach ($order->attachments()->where('kind', OrderAttachment::KIND_SIGNED_INVOICE)->with('media')->get() as $old) {
                    $oldMedia = $old->media;
                    $old->delete();
                    if ($oldMedia) {
                        $mediaService->delete($oldMedia);
                    }
                    $replaced = true;
                }
            }

            $attachment = $order->attachments()->create([
                'media_id' => $media->id,
                'kind' => $kind,
                'label' => trim((string) ($data['label'] ?? '')) ?: null,
                'created_by' => $request->user()->id,
            ]);

            return [$attachment, $replaced];
        });

        if ($signed) {
            $notifier->signedInvoiceUploaded($order, $replaced);
        } else {
            $notifier->attachmentAdded($order, $attachment->load('media'));
        }

        return $this->created(new OrderResource($order->fresh()));
    }

    public function destroy(Order $order, OrderAttachment $attachment, MediaService $mediaService)
    {
        if ((int) $attachment->order_id !== (int) $order->id) {
            throw ApiException::notFound();
        }

        DB::transaction(function () use ($attachment, $mediaService) {
            $media = $attachment->media;
            $attachment->delete();
            if ($media) {
                $mediaService->delete($media); // berkas privat hanya dirujuk lampiran ini
            }
        });

        return $this->data(new OrderResource($order->fresh()));
    }
}
