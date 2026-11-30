@extends('mail.layout', ['title' => __('requests.mail.status.subject', ['number' => $request->number, 'status' => $statusLabel])])

@section('content')
    @php
        use App\Mail\Requests\RequestMailable as F;
        $kind = $request->kind();
        $to = $history->to_status;
        $introKey = 'requests.mail.status.intro.'.$kind.'.'.$to;
    @endphp
    <p style="margin:0 0 16px;">{{ __('account.mail.greeting', ['name' => $request->pic_name]) }}</p>
    <p style="margin:0 0 16px;">
        {{ \Illuminate\Support\Facades\Lang::has($introKey) ? __($introKey, ['number' => $request->number]) : __('requests.mail.status.intro.default', ['number' => $request->number, 'status' => $statusLabel]) }}
    </p>

    @if ($request instanceof \App\Models\SampleRequest && $to === 'approved' && $request->shipping_payer)
        <p style="margin:0 0 16px;">{{ __('requests.mail.status.payer.'.$request->shipping_payer) }}</p>
    @endif

    @php $approvedRows = $request instanceof \App\Models\SampleRequest && $to === 'approved' ? (array) ($history->meta['approvedItems'] ?? []) : []; @endphp
    @if ($approvedRows)
        <p style="margin:0 0 6px;color:#6b7280;">{{ __('requests.mail.label.approved_quantity') }}</p>
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:0 0 16px;border:1px solid #e5e7eb;border-radius:6px;font-size:14px;">
            @foreach ($approvedRows as $row)
                <tr>
                    <td style="padding:8px 14px;{{ $loop->first ? '' : 'border-top:1px solid #f3f4f6;' }}">{{ \App\Support\I18n::pick($row['productName'] ?? null, $locale ?? app()->getLocale()) }}</td>
                    <td style="padding:8px 14px;text-align:right;white-space:nowrap;{{ $loop->first ? '' : 'border-top:1px solid #f3f4f6;' }}"><strong>{{ F::quantity((float) ($row['quantity'] ?? 0), $locale ?? app()->getLocale()) }} {{ $row['unit'] ?? '' }}</strong></td>
                </tr>
            @endforeach
        </table>
    @endif

    @if ($request instanceof \App\Models\SampleRequest && $to === 'shipped')
        <p style="margin:0 0 16px;">
            {{ __('requests.mail.label.courier') }}: <strong>{{ $request->courier }}</strong><br>
            {{ __('requests.mail.label.tracking_number') }}: <strong>{{ $request->tracking_number }}</strong><br>
            {{ __('requests.mail.label.shipped_at') }}: {{ F::dateTime($request->shipped_at) }}
        </p>
    @endif

    @if ($history->note)
        <p style="margin:0 0 6px;color:#6b7280;">{{ $to === 'rejected' ? __('requests.mail.label.reason') : __('requests.mail.label.note') }}</p>
        <p style="margin:0 0 16px;padding:10px 14px;background-color:#f9fafb;border-radius:6px;">{{ $history->note }}</p>
    @endif

    {{-- Lampiran perubahan status (ASUMSI A-112): hanya nama berkas, dibuka lewat halaman pelacakan bertoken. --}}
    @php $files = $history->attachments()->get(); @endphp
    @if ($files->isNotEmpty())
        <p style="margin:0 0 6px;color:#6b7280;">{{ __('requests.mail.label.attachments') }}</p>
        <ul style="margin:0 0 8px;padding-left:20px;">
            @foreach ($files as $file)
                <li>{{ $file->original_name }}</li>
            @endforeach
        </ul>
        <p style="margin:0 0 16px;color:#6b7280;font-size:13px;">{{ __('requests.mail.label.attachments_hint') }}</p>
    @endif

    @include('mail.requests.partials.summary', ['request' => $request])
    @include('mail.partials.button', ['url' => $trackingUrl, 'label' => __('requests.mail.track_button')])
@endsection
