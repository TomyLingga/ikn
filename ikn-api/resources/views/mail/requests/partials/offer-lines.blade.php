{{-- Baris penawaran harga RFQ (ASUMSI A-106). Pakai: @include('mail.requests.partials.offer-lines', ['offer' => $offer]) --}}
@php
    use App\Mail\Requests\RequestMailable as F;
    use App\Services\Commerce\RfqOfferNotifier as N;
    use App\Support\I18n;
    use App\Support\Money;
    $currency = $offer->currencyCode();
@endphp
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:0 0 16px;border:1px solid #e5e7eb;border-radius:6px;font-size:14px;border-collapse:separate;">
    <tr style="background-color:#f9fafb;">
        <td style="padding:8px 12px;color:#6b7280;">{{ __('offers.mail.label.product') }}</td>
        <td style="padding:8px 12px;color:#6b7280;text-align:right;">{{ __('offers.mail.label.qty') }}</td>
        <td style="padding:8px 12px;color:#6b7280;text-align:right;">{{ __('offers.mail.label.unit_price') }}</td>
        <td style="padding:8px 12px;color:#6b7280;text-align:right;">{{ __('offers.mail.label.line_total') }}</td>
    </tr>
    @foreach ($offer->offerLines() as $line)
        @php $snap = $line->product_snapshot ?? []; @endphp
        <tr>
            <td style="padding:8px 12px;border-top:1px solid #f3f4f6;">
                {{ I18n::pick($snap['name'] ?? null, $locale ?? app()->getLocale()) }}
                @if ($line->note)
                    <br><span style="color:#6b7280;font-size:13px;">{{ $line->note }}</span>
                @endif
            </td>
            <td style="padding:8px 12px;border-top:1px solid #f3f4f6;text-align:right;white-space:nowrap;">{{ F::quantity((float) $line->qty, $locale ?? app()->getLocale()) }} {{ $snap['unit'] ?? '' }}</td>
            <td style="padding:8px 12px;border-top:1px solid #f3f4f6;text-align:right;white-space:nowrap;">{{ Money::format($line->unitPriceMinor(), $currency) }}</td>
            <td style="padding:8px 12px;border-top:1px solid #f3f4f6;text-align:right;white-space:nowrap;">{{ Money::format($line->lineTotalMinor(), $currency) }}</td>
        </tr>
    @endforeach
    <tr>
        <td colspan="3" style="padding:8px 12px;border-top:1px solid #e5e7eb;font-weight:bold;">{{ __('offers.mail.label.subtotal') }}</td>
        <td style="padding:8px 12px;border-top:1px solid #e5e7eb;text-align:right;font-weight:bold;white-space:nowrap;">{{ Money::format($offer->subtotalMinor(), $currency) }}</td>
    </tr>
</table>
<p style="margin:0 0 8px;color:#6b7280;font-size:13px;">{{ __('offers.mail.label.excl') }}</p>
@if ($offer->valid_until)
    <p style="margin:0 0 16px;">{{ __('offers.mail.label.valid_until') }}: <strong>{{ N::dateTime($offer->valid_until) }}</strong></p>
@endif
@if ($offer->note)
    <p style="margin:0 0 6px;color:#6b7280;">{{ __('offers.mail.label.note') }}</p>
    <p style="margin:0 0 16px;padding:10px 14px;background-color:#f9fafb;border-radius:6px;">{{ $offer->note }}</p>
@endif
