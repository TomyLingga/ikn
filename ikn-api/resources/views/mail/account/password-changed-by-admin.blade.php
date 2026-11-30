@extends('mail.layout', ['title' => __('account.mail.password_changed.subject')])

@section('content')
    <p style="margin:0 0 16px;">{{ __('account.mail.greeting', ['name' => $user->name]) }}</p>
    <p style="margin:0 0 16px;">{{ __('account.mail.password_changed.intro', ['email' => $user->email, 'time' => $changedAt]) }}</p>
    <p style="margin:0 0 16px;">{{ __('account.mail.password_changed.signed_out') }}</p>
    @include('mail.partials.button', ['url' => $url, 'label' => __('account.mail.password_changed.button')])
    <p style="margin:0 0 8px;">{{ __(! empty($mustChange) ? 'account.mail.password_changed.must_change' : 'account.mail.password_changed.change') }}</p>
    <p style="margin:0;color:#6b7280;">{{ __('account.mail.password_changed.contact') }}</p>
@endsection
