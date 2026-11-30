@extends('mail.layout', ['title' => __('requests.mail.received.subject', ['kind' => $kindLabel, 'number' => $request->number])])

@section('content')
    <p style="margin:0 0 16px;">{{ __('account.mail.greeting', ['name' => $request->pic_name]) }}</p>
    <p style="margin:0 0 16px;">{{ __('requests.mail.received.intro', ['kind' => mb_strtolower($kindLabel), 'number' => $request->number]) }}</p>
    @include('mail.requests.partials.summary', ['request' => $request])
    <p style="margin:0 0 8px;">{{ __('requests.mail.track_hint') }}</p>
    @include('mail.partials.button', ['url' => $trackingUrl, 'label' => __('requests.mail.track_button')])
@endsection
