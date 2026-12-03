@extends('mail.layout', ['title' => __('wbs.mail.new.subject', ['code' => $code])])

@section('content')
    <p style="margin:0 0 16px;">{{ $admin ? __('account.mail.greeting', ['name' => $admin->name]) : __('account.mail.greeting_plain') }}</p>
    <p style="margin:0 0 16px;">{{ __('wbs.mail.new.intro') }}</p>
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:0 0 16px;border:1px solid #e5e7eb;border-radius:6px;font-size:14px;">
        <tr>
            <td style="padding:8px 14px;color:#6b7280;width:30%;">{{ __('wbs.mail.label.code') }}</td>
            <td style="padding:8px 14px;"><strong>{{ $code }}</strong></td>
        </tr>
        <tr>
            <td style="padding:8px 14px;color:#6b7280;">{{ __('wbs.mail.label.received_at') }}</td>
            <td style="padding:8px 14px;">{{ $receivedAt }}</td>
        </tr>
    </table>
    <p style="margin:0 0 16px;font-size:13px;color:#6b7280;">{{ __('wbs.mail.new.privacy') }}</p>
    @include('mail.partials.button', ['url' => $adminUrl, 'label' => __('wbs.mail.new.button')])
@endsection
