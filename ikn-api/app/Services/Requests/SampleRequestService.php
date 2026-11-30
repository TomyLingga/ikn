<?php

namespace App\Services\Requests;

use App\Models\SampleRequest;
use App\Models\SampleRequestItem;
use App\Models\User;
use App\Support\I18n;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * Permintaan sampel (ASUMSI A-101, A-112). Pemohon hanya memilih produk + catatan; jumlah sampel ditentukan tim IKN.
 * Disetujui = penanggung ongkir wajib (ikn|customer) + jumlah dan satuan per baris + catatan opsional; ditolak = alasan
 * wajib; dikirim = kurir + nomor resi (+ tanggal kirim). Setiap transisi boleh membawa lampiran (mis. Delivery Order).
 * Ongkir yang ditanggung pemohon dibayar di luar aplikasi: aplikasi hanya mencatat penanggung, status, dan resi.
 */
class SampleRequestService
{
    public function __construct(
        private RequestIntake $intake,
        private RequesterData $requester,
        private RequestWorkflow $workflow,
        private RequestStatusAttachments $attachments,
    ) {
    }

    public function submit(array $data, ?User $customer, array $source = []): SampleRequest
    {
        $same = (bool) ($data['shippingSameAsCompany'] ?? false);
        $shipping = $this->requester->address(
            $same ? (array) $data['companyAddress'] : (array) $data['shippingAddress'],
            $same ? 'companyAddress' : 'shippingAddress'
        );

        /** @var SampleRequest $request */
        $request = $this->intake->create(SampleRequest::class, $data, [
            'shipping_same_as_company' => $same,
            'shipping_address' => $shipping,
        ], $customer, $source);

        return $request;
    }

    /**
     * Perubahan status oleh admin. $data = input tervalidasi UpdateSampleRequestStatusRequest.
     *
     * @param  array<int, UploadedFile>  $files  lampiran opsional (Delivery Order, packing list, AWB)
     *
     * @throws \App\Exceptions\ApiException 409 INVALID_TRANSITION
     * @throws ValidationException 422 bila jumlah disetujui tidak lengkap
     */
    public function changeStatus(SampleRequest $request, array $data, User $admin, array $files = []): SampleRequest
    {
        $to = (string) $data['status'];
        $note = $data['note'] ?? null;
        $attributes = [];
        $meta = [];
        $approved = [];

        switch ($to) {
            case SampleRequest::STATUS_APPROVED:
                $approved = $this->approvedItems($request, (array) ($data['items'] ?? []));
                $attributes = ['shipping_payer' => $data['shippingPayer'], 'decision_note' => $note];
                $meta = [
                    'shippingPayer' => $data['shippingPayer'],
                    'approvedItems' => array_values(array_map(fn (array $row) => [
                        'itemId' => $row['item']->id,
                        'productName' => I18n::normalize($row['item']->product_name),
                        'quantity' => $row['quantity'],
                        'unit' => $row['unit'],
                    ], $approved)),
                ];
                break;
            case SampleRequest::STATUS_REJECTED:
                $attributes = ['decision_note' => $note];
                break;
            case SampleRequest::STATUS_SHIPPED:
                $shippedAt = ! empty($data['shippedAt']) ? Carbon::parse($data['shippedAt']) : now();
                $attributes = ['courier' => trim((string) $data['courier']), 'tracking_number' => trim((string) $data['trackingNumber']), 'shipped_at' => $shippedAt];
                $meta = ['courier' => $attributes['courier'], 'trackingNumber' => $attributes['tracking_number'], 'shippedAt' => $shippedAt->toApiString()];
                break;
            case SampleRequest::STATUS_DELIVERED:
                $attributes = ['delivered_at' => ! empty($data['deliveredAt']) ? Carbon::parse($data['deliveredAt']) : now()];
                break;
        }

        $media = $files ? $this->attachments->upload($files, $admin) : [];

        try {
            return $this->workflow->transition($request, $to, $admin, $note, $attributes, $meta, true, null, function ($locked, $history) use ($approved, $media) {
                foreach ($approved as $row) {
                    $row['item']->forceFill(['approved_quantity' => $row['quantity'], 'approved_unit' => $row['unit']])->save();
                }
                if ($media) {
                    $this->attachments->attach($history, $media);
                }
            });
        } catch (\Throwable $e) {
            $this->attachments->discard($media);
            throw $e;
        }
    }

    /**
     * Jumlah disetujui untuk SEMUA baris sampel: satu entri per baris, satuan kosong = satuan produk (snapshot baris).
     *
     * @return array<int, array{item: SampleRequestItem, quantity: float, unit: ?string}>
     */
    private function approvedItems(SampleRequest $request, array $rows): array
    {
        $items = $request->items()->get()->keyBy('id');
        $out = [];
        $errors = [];

        foreach (array_values($rows) as $index => $row) {
            $item = $items->get((int) ($row['id'] ?? 0));
            if (! $item) {
                $errors['items.'.$index.'.id'] = [__('requests.approved_item_invalid')];
                continue;
            }
            $unit = trim((string) ($row['approvedUnit'] ?? ''));
            $out[$item->id] = [
                'item' => $item,
                'quantity' => round((float) $row['approvedQuantity'], 2),
                'unit' => $unit !== '' ? $unit : $item->unit,
            ];
        }

        if (! $errors && count($out) !== $items->count()) {
            $errors['items'] = [__('requests.approved_items_required')];
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        // Urutan baris permintaan, bukan urutan input.
        return $items->keys()->map(fn ($id) => $out[$id])->all();
    }
}
