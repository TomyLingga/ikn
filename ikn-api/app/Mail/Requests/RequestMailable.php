<?php

namespace App\Mail\Requests;

use App\Models\QuoteRequest;
use App\Models\SampleRequest;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Carbon;

/**
 * Dasar email permintaan RFQ/sampel (ASUMSI A-100): antrean, bahasa = locale permintaan (pemohon) atau 'id' (admin).
 * Email ke pemohon selalu memuat tautan pelacakan bertoken; email admin menautkan ke panel admin.
 */
abstract class RequestMailable extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    /** @var QuoteRequest|SampleRequest */
    public $request;

    /** @param  QuoteRequest|SampleRequest  $request */
    public function __construct($request, ?string $locale = null)
    {
        // Queued (ShouldQueue + SerializesModels): keep models without loaded relations. An offer's quoteRequest pointing
        // back to a request with its offers loaded is a cycle; serializing it recursed until PHP crashed (2026-11-30).
        $this->request = $request->withoutRelations();
        $this->locale = $locale ?? $request->preferredLocale();
    }

    protected function trans(string $key, array $replace = []): string
    {
        return __($key, $replace, $this->locale);
    }

    protected function frontendUrl(string $path = ''): string
    {
        return rtrim((string) config('ikn.frontend_url'), '/').'/'.ltrim($path, '/');
    }

    protected function kindLabel(): string
    {
        return $this->trans('requests.kind.'.$this->request->kind());
    }

    protected function baseData(array $extra = []): array
    {
        $this->request->loadMissing('items');

        return array_merge([
            'request' => $this->request,
            'kindLabel' => $this->kindLabel(),
            'trackingUrl' => $this->request->trackingUrl(),
            'locale' => $this->locale,
        ], $extra);
    }

    /** "28 Sep 2026 09:24 WIB" (zona aplikasi). */
    public static function dateTime(?Carbon $date): string
    {
        return $date ? $date->copy()->setTimezone(config('app.timezone'))->format('d M Y H:i').' WIB' : '-';
    }

    /** Jumlah tanpa nol desimal yang tidak perlu: 5 = "5", 2.5 = "2,5" (id) / "2.5" (en). */
    public static function quantity(float $value, string $locale): string
    {
        $decimals = floor($value) == $value ? 0 : (round($value, 1) == round($value, 2) ? 1 : 2);

        return $locale === 'en' ? number_format($value, $decimals, '.', ',') : number_format($value, $decimals, ',', '.');
    }
}
