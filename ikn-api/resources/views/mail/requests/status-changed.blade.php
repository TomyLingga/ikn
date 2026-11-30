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

    @include('mail.requests.partials.summary', ['request' => $request])
    @include('mail.partials.button', ['url' => $trackingUrl, 'label' => __('requests.mail.track_button')])
@endsection
