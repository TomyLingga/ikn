@extends('mail.layout', ['title' => __('offers.mail.admin.subject.'.$event, ['number' => $request->number, 'company' => $request->company_name])])

@section('content')
    @php
        use App\Services\Commerce\RfqOfferNotifier as N;
    @endphp
    <p style="margin:0 0 16px;">{{ $admin ? __('account.mail.greeting', ['name' => $admin->name]) : __('account.mail.greeting_plain') }}</p>
    <p style="margin:0 0 16px;">{{ __('offers.mail.admin.intro.'.$event, ['company' => $request->company_name, 'number' => $request->number, 'round' => $offer->round, 'until' => N::dateTime($offer->valid_until)]) }}</p>
    @if ($event === 'rejected' && $offer->response_note)
        <p style="margin:0 0 6px;color:#6b7280;">{{ __('offers.mail.label.reason') }}</p>
        <p style="margin:0 0 16px;padding:10px 14px;background-color:#f9fafb;border-radius:6px;">{{ $offer->response_note }}</p>
    @endif
    @include('mail.requests.partials.offer-lines', ['offer' => $offer])
    @include('mail.partials.button', ['url' => $adminUrl, 'label' => __('requests.mail.open_admin')])
@endsection
