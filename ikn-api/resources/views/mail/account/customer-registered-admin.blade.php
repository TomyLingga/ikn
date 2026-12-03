@extends('mail.layout', ['title' => __('account.mail.registered_admin.subject', ['name' => $customer->name])])

@section('content')
    <p style="margin:0 0 16px;">{{ $admin ? __('account.mail.greeting', ['name' => $admin->name]) : __('account.mail.greeting_plain') }}</p>
    <p style="margin:0 0 16px;">{{ __('account.mail.registered_admin.intro') }}</p>
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:0 0 16px;border:1px solid #e5e7eb;border-radius:6px;font-size:14px;">
        <tr>
            <td style="padding:8px 14px;color:#6b7280;width:30%;">{{ __('account.mail.registered_admin.label.name') }}</td>
            <td style="padding:8px 14px;">{{ $customer->name }}</td>
        </tr>
        @if ($profile && $profile->company)
            <tr>
                <td style="padding:8px 14px;color:#6b7280;">{{ __('account.mail.registered_admin.label.company') }}</td>
                <td style="padding:8px 14px;">{{ $profile->company }}</td>
            </tr>
        @endif
        <tr>
            <td style="padding:8px 14px;color:#6b7280;">Email</td>
            <td style="padding:8px 14px;">{{ $customer->email }}</td>
        </tr>
        @if ($profile && $profile->phone)
            <tr>
                <td style="padding:8px 14px;color:#6b7280;">{{ __('account.mail.registered_admin.label.phone') }}</td>
                <td style="padding:8px 14px;">{{ $profile->phone }}</td>
            </tr>
        @endif
        @if ($profile && $profile->country_code)
            <tr>
                <td style="padding:8px 14px;color:#6b7280;">{{ __('account.mail.registered_admin.label.country') }}</td>
                <td style="padding:8px 14px;">{{ $profile->country_code }}</td>
            </tr>
        @endif
    </table>
    <p style="margin:0 0 16px;font-size:13px;color:#6b7280;">{{ __('account.mail.registered_admin.note') }}</p>
    @include('mail.partials.button', ['url' => $adminUrl, 'label' => __('account.mail.registered_admin.button')])
@endsection
