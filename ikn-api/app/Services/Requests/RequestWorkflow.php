<?php

namespace App\Services\Requests;

use App\Exceptions\ApiException;
use App\Models\QuoteRequest;
use App\Models\RequestStatusHistory;
use App\Models\SampleRequest;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Satu pintu perubahan status permintaan RFQ dan sampel (ASUMSI A-100). Mengunci baris, memeriksa tabel
 * TRANSITIONS model, menulis kolom tambahan, mencatat riwayat, lalu memberi tahu pemohon setelah transaksi selesai.
 */
class RequestWorkflow
{
    public function __construct(private RequestNotifier $notifier)
    {
    }

    /**
     * @template T of QuoteRequest|SampleRequest
     *
     * @param  T  $request
     * @param  array  $attributes  kolom lain yang ikut diubah (mis. shipping_payer, courier)
     * @param  array  $meta  disimpan di riwayat (mis. {shippingPayer, courier, trackingNumber})
     * @param  \Closure|null  $allowedFor  pembatas tujuan yang dihitung dari baris TERKUNCI (mis. ubah status manual
     *                                    admin = QuoteRequest::manualTransitions()); null = hanya TRANSITIONS
     * @param  \Closure|null  $within  dipanggil di dalam transaksi yang sama setelah riwayat ditulis, dengan
     *                                 ($locked, $history): tulisan terkait (jumlah sampel disetujui, lampiran status)
     *                                 ikut batal bila transisi gagal
     * @return T
     *
     * @throws ApiException 409 INVALID_TRANSITION
     */
    public function transition($request, string $to, ?User $actor, ?string $note = null, array $attributes = [], array $meta = [], bool $notify = true, ?\Closure $allowedFor = null, ?\Closure $within = null)
    {
        $class = get_class($request);

        [$fresh, $history] = DB::transaction(function () use ($class, $request, $to, $actor, $note, $attributes, $meta, $allowedFor, $within) {
            /** @var QuoteRequest|SampleRequest $locked */
            $locked = $class::whereKey($request->getKey())->lockForUpdate()->firstOrFail();
            $from = $locked->status;
            $allowed = $locked->allowedTransitions();
            if ($allowedFor) {
                $allowed = array_values(array_intersect($allowed, (array) $allowedFor($locked)));
            }

            if (! in_array($to, $class::STATUSES, true) || ! in_array($to, $allowed, true)) {
                throw ApiException::conflict('INVALID_TRANSITION', __('requests.invalid_transition', [
                    'from' => __('requests.status.'.$locked->kind().'.'.$from),
                    'to' => in_array($to, $class::STATUSES, true) ? __('requests.status.'.$locked->kind().'.'.$to) : $to,
                ]), ['from' => $from, 'to' => $to, 'allowed' => $allowed]);
            }

            $locked->forceFill(array_merge($attributes, ['status' => $to, 'status_changed_at' => now()]))->save();
            $history = $this->record($locked, $from, $to, $actor, $note, $meta);
            if ($within) {
                $within($locked, $history);
            }

            return [$locked, $history];
        });

        if ($notify) {
            $this->notifier->statusChanged($fresh, $history);
        }

        return $fresh;
    }

    /** @param  QuoteRequest|SampleRequest  $request */
    public function record($request, ?string $from, string $to, ?User $actor, ?string $note = null, array $meta = [], ?string $actorType = null): RequestStatusHistory
    {
        $note = $note !== null && trim($note) !== '' ? trim($note) : null;

        return $request->histories()->create([
            'from_status' => $from,
            'to_status' => $to,
            'note' => $note,
            'actor_type' => $actorType ?? self::actorType($actor),
            'actor_id' => $actor?->id,
            'actor_name' => $actor ? $actor->name : ($actorType === RequestStatusHistory::ACTOR_GUEST ? $request->pic_name : null),
            'meta' => $meta ?: null,
            'created_at' => now(),
        ]);
    }

    public static function actorType(?User $actor): string
    {
        if (! $actor) {
            return RequestStatusHistory::ACTOR_SYSTEM;
        }

        return $actor->isAdmin() ? RequestStatusHistory::ACTOR_ADMIN : RequestStatusHistory::ACTOR_CUSTOMER;
    }
}
