<?php

namespace App\Services\Requests;

use App\Models\QuoteRequest;
use App\Models\RequestStatusHistory;
use App\Models\SampleRequest;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Pembuatan permintaan RFQ/sampel bersama: nomor berurutan, blok pemohon, baris produk, token pelacakan, riwayat
 * pertama (from_status null), lalu notifikasi admin + email konfirmasi pemohon setelah transaksi selesai.
 */
class RequestIntake
{
    public function __construct(
        private RequestNumberGenerator $numbers,
        private RequesterData $requester,
        private RequestWorkflow $workflow,
        private RequestNotifier $notifier,
    ) {
    }

    /**
     * @param  class-string<QuoteRequest|SampleRequest>  $class
     * @param  array  $data  input tervalidasi (blok pemohon + items)
     * @param  array|\Closure  $extra  kolom khusus jenis permintaan (sudah dinormalkan); closure dipanggil setelah blok
     *                                  pemohon dan baris produk lolos validasi, jadi unggahan berkas tidak terjadi untuk
     *                                  permintaan yang akhirnya ditolak 422
     * @param  User|null  $customer  customer login; null = tamu
     * @return QuoteRequest|SampleRequest
     */
    public function create(string $class, array $data, array|\Closure $extra, ?User $customer, array $source = [])
    {
        $attributes = $this->requester->attributes($data);
        // Sampel: pemohon tidak mengisi jumlah (ASUMSI A-112).
        $items = $this->requester->items((array) $data['items'], $class !== SampleRequest::class);
        if ($extra instanceof \Closure) {
            $extra = (array) $extra();
        }
        $locale = $customer ? $customer->preferredLocale() : app()->getLocale();

        $request = DB::transaction(function () use ($class, $attributes, $extra, $items, $customer, $source, $locale) {
            /** @var QuoteRequest|SampleRequest $model */
            $model = new $class();
            $model->forceFill($attributes + $extra + [
                'number' => $this->numbers->next($class::NUMBER_PREFIX, $model->getTable()),
                'status' => $class::STATUS_NEW,
                'user_id' => $customer?->id,
                'locale' => in_array($locale, User::LOCALES, true) ? $locale : 'id',
                'tracking_token' => Str::random((int) config('requests.tracking_token_length', 48)),
                'source' => array_filter($source) ?: null,
                'status_changed_at' => now(),
            ])->save();

            $model->items()->createMany($items);
            $this->workflow->record(
                $model,
                null,
                $class::STATUS_NEW,
                $customer,
                null,
                [],
                $customer ? RequestStatusHistory::ACTOR_CUSTOMER : RequestStatusHistory::ACTOR_GUEST
            );

            return $model;
        });

        $this->notifier->submitted($request);

        return $request;
    }
}
