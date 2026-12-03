@extends('mail.layout', ['title' => __('requests.mail.admin.subject', ['kind' => $kindLabel, 'number' => $request->number, 'company' => $request->company_name])])

@section('content')
    <p style="margin:0 0 16px;">{{ $admin ? __('account.mail.greeting', ['name' => $admin->name]) : __('account.mail.greeting_plain') }}</p>
    <p style="margin:0 0 16px;">{{ __('requests.mail.admin.intro', ['kind' => mb_strtolower($kindLabel), 'number' => $request->number, 'company' => $request->company_name]) }}</p>
    @include('mail.requests.partials.summary', ['request' => $request])
    @include('mail.partials.button', ['url' => $adminUrl, 'label' => __('requests.mail.open_admin')])
@endsection
