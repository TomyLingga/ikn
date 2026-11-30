{{-- Ringkasan permintaan RFQ/sampel: perusahaan, PIC, baris produk. Pakai: @include('mail.requests.partials.summary', ['request' => $request]) --}}
@php
    use App\Mail\Requests\RequestMailable as F;
    use App\Support\I18n;
    $loc = $locale ?? app()->getLocale();
@endphp
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:0 0 16px;border:1px solid #e5e7eb;border-radius:6px;font-size:14px;">
    <tr>
        <td style="padding:10px 14px;background-color:#f9fafb;border-bottom:1px solid #e5e7eb;" colspan="2">
            <strong>{{ $request->number }}</strong>
        </td>
    </tr>
    <tr>
        <td style="padding:8px 14px;color:#6b7280;width:40%;">{{ __('requests.mail.label.company', [], $loc) }}</td>
        <td style="padding:8px 14px;">{{ $request->company_name }} ({{ $request->businessTypeLabel($loc) }})</td>
    </tr>
    <tr>
        <td style="padding:8px 14px;color:#6b7280;">{{ __('requests.mail.label.pic', [], $loc) }}</td>
        <td style="padding:8px 14px;">{{ $request->pic_name }}, {{ $request->pic_phone }}, {{ $request->pic_email }}</td>
    </tr>
    <tr>
        <td style="padding:8px 14px;color:#6b7280;">{{ __('requests.mail.label.address', [], $loc) }}</td>
        <td style="padding:8px 14px;">{{ $request::addressText($request->company_address, $loc) }}</td>
    </tr>
    @if ($request instanceof \App\Models\SampleRequest)
        <tr>
            <td style="padding:8px 14px;color:#6b7280;">{{ __('requests.mail.label.shipping_address', [], $loc) }}</td>
            <td style="padding:8px 14px;">{{ $request::addressText($request->shipping_address, $loc) }}</td>
        </tr>
    @endif
    @foreach ($request->items as $item)
        <tr>
            <td style="padding:8px 14px;color:#6b7280;border-top:1px solid #f3f4f6;">{{ I18n::pick($item->product_name, $loc) }}</td>
            <td style="padding:8px 14px;border-top:1px solid #f3f4f6;">
                @if ($item instanceof \App\Models\SampleRequestItem)
                    {{-- Sampel: jumlah ditentukan tim IKN (ASUMSI A-112); jumlah dari pemohon hanya ada di data lama. --}}
                    @if ($item->approvedQuantity() !== null)
                        {{ F::quantity($item->approvedQuantity(), $loc) }} {{ $item->approved_unit }}
                    @elseif ($item->requestedQuantity() !== null)
                        {{ F::quantity($item->requestedQuantity(), $loc) }} {{ $item->unit }} <span style="color:#6b7280;font-size:13px;">({{ __('requests.mail.label.requested_legacy', [], $loc) }})</span>
                    @else
                        <span style="color:#6b7280;">{{ __('requests.mail.label.quantity_by_team', [], $loc) }}</span>
                    @endif
                @else
                    {{ F::quantity($item->quantityValue(), $loc) }} {{ $item->unit }}
                @endif
                @if ($item->spec_note)
                    <br><span style="color:#6b7280;font-size:13px;">{{ $item->spec_note }}</span>
                @endif
            </td>
        </tr>
    @endforeach
    @if ($request->remark)
        <tr>
            <td style="padding:8px 14px;color:#6b7280;border-top:1px solid #f3f4f6;">{{ __('requests.mail.label.remark', [], $loc) }}</td>
            <td style="padding:8px 14px;border-top:1px solid #f3f4f6;">{{ $request->remark }}</td>
        </tr>
    @endif
</table>
