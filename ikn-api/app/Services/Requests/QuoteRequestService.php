<?php

namespace App\Services\Requests;

use App\Models\Media;
use App\Models\QuoteRequest;
use App\Models\User;
use App\Services\Media\MediaService;
use Illuminate\Http\UploadedFile;

/**
 * Permintaan penawaran harga (RFQ, ASUMSI A-100). Satu pintu pembuatan dan perubahan status RFQ.
 *
 * Titik perluasan untuk penawaran harga (agen berikutnya): status baru ditambahkan di QuoteRequest::STATUSES dan
 * QuoteRequest::TRANSITIONS, lalu service penawaran memanggil transition() di sini (bukan menulis kolom status
 * sendiri) agar riwayat, email, dan lonceng pemohon tetap terkirim.
 */
class QuoteRequestService
{
    public function __construct(
        private RequestIntake $intake,
        private RequestWorkflow $workflow,
        private MediaService $media,
        private RequestStatusAttachments $attachments,
    ) {
    }

    /**
     * Berkas diunggah hanya setelah data pemohon dan item lolos validasi (closure $extra RequestIntake). Bila pembuatan
     * tetap gagal setelah unggah (mis. galat DB), berkas yang belum dirujuk RFQ mana pun dihapus agar tidak yatim.
     */
    public function submit(array $data, ?User $customer, ?UploadedFile $attachment = null, array $source = []): QuoteRequest
    {
        $media = null;
        try {
            /** @var QuoteRequest $request */
            $request = $this->intake->create(QuoteRequest::class, $data, function () use (&$media, $attachment, $customer) {
                $media = $attachment
                    ? $this->media->upload(
                        $attachment,
                        'quote-requests',
                        Media::DISK_PRIVATE,
                        $customer,
                        config('requests.attachment_mimes'),
                        (int) config('requests.attachment_max_kb')
                    )
                    : null;

                return ['attachment_media_id' => $media?->id];
            }, $customer, $source);
        } catch (\Throwable $e) {
            if ($media && ! QuoteRequest::where('attachment_media_id', $media->id)->exists()) {
                $this->media->delete($media);
            }
            throw $e;
        }

        return $request;
    }

    /**
     * Ubah status manual oleh admin: tujuan dibatasi QuoteRequest::manualTransitions() yang dihitung dari baris
     * terkunci, jadi dua admin (atau admin dan customer yang sedang menjawab penawaran) tidak bisa memindahkan RFQ
     * berdasarkan status basi. Selama ada putaran penawaran berjalan (quoted/accepted) admin hanya bisa menutup atau
     * membatalkan; status penawaran lain hanya lewat RfqOfferService.
     *
     * Lampiran opsional (ASUMSI A-112) ditautkan ke baris riwayat di transaksi yang sama; gagal = berkas dihapus lagi.
     *
     * @param  array<int, UploadedFile>  $files
     *
     * @throws \App\Exceptions\ApiException 409 INVALID_TRANSITION
     */
    public function manualTransition(QuoteRequest $request, string $to, User $admin, ?string $note = null, array $files = []): QuoteRequest
    {
        $media = $files ? $this->attachments->upload($files, $admin) : [];

        try {
            return $this->workflow->transition(
                $request,
                $to,
                $admin,
                $note,
                [],
                [],
                true,
                fn (QuoteRequest $locked) => $locked->manualTransitions(),
                fn ($locked, $history) => $media ? $this->attachments->attach($history, $media) : null,
            );
        } catch (\Throwable $e) {
            $this->attachments->discard($media);
            throw $e;
        }
    }

    /**
     * Ubah status RFQ (admin, atau service lain seperti penawaran harga).
     *
     * @throws \App\Exceptions\ApiException 409 INVALID_TRANSITION
     */
    public function transition(QuoteRequest $request, string $to, ?User $actor, ?string $note = null, array $attributes = [], array $meta = [], bool $notify = true): QuoteRequest
    {
        return $this->workflow->transition($request, $to, $actor, $note, $attributes, $meta, $notify);
    }
}
