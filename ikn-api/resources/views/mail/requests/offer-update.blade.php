@extends('mail.layout', ['title' => __('offers.mail.subject.'.$event, ['number' => $request->number])])

@section('content')
    @php
        use App\Services\Commerce\RfqOfferNotifier as N;
    @endphp
    <p style="margin:0 0 16px;">{{ __('account.mail.greeting', ['name' => $request->pic_name]) }}</p>
    <p style="margin:0 0 16px;">{{ __('offers.mail.intro.'.$event, ['number' => $request->number, 'until' => N::dateTime($offer->valid_until)]) }}</p>

    @if ($event !== 'expired')
        @include('mail.requests.partials.offer-lines', ['offer' => $offer])
        <p style="margin:0 0 16px;">{{ $event === 'counter_accepted' ? __('offers.mail.checkout_hint') : __('offers.mail.login_hint', ['email' => $request->pic_email]) }}</p>
        @include('mail.partials.button', ['url' => $request->user_id ? $portalUrl : $trackingUrl, 'label' => __('offers.mail.button')])
    @else
        @include('mail.partials.button', ['url' => $trackingUrl, 'label' => __('requests.mail.track_button')])
    @endif
    <p style="margin:16px 0 0;color:#6b7280;font-size:13px;">{{ __('requests.mail.track_hint') }} <a href="{{ $trackingUrl }}">{{ $trackingUrl }}</a></p>
@endsection
