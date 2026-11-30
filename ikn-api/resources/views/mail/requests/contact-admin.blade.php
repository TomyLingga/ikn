@extends('mail.layout', ['title' => __('requests.mail.contact.subject', ['name' => $contact->name])])

@section('content')
    <p style="margin:0 0 16px;">{{ __('account.mail.greeting', ['name' => $admin->name]) }}</p>
    <p style="margin:0 0 16px;">{{ __('requests.mail.contact.intro', ['name' => $contact->name]) }}</p>
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:0 0 16px;border:1px solid #e5e7eb;border-radius:6px;font-size:14px;">
        <tr>
            <td style="padding:8px 14px;color:#6b7280;width:30%;">Email</td>
            <td style="padding:8px 14px;">{{ $contact->email }}</td>
        </tr>
        @if ($contact->phone)
            <tr>
                <td style="padding:8px 14px;color:#6b7280;">{{ __('requests.mail.label.phone') }}</td>
                <td style="padding:8px 14px;">{{ $contact->phone }}</td>
            </tr>
        @endif
        @if ($contact->subject)
            <tr>
                <td style="padding:8px 14px;color:#6b7280;">{{ __('requests.mail.label.subject') }}</td>
                <td style="padding:8px 14px;">{{ $contact->subject }}</td>
            </tr>
        @endif
    </table>
    <p style="margin:0 0 16px;padding:10px 14px;background-color:#f9fafb;border-radius:6px;white-space:pre-line;">{{ $contact->message }}</p>
    @include('mail.partials.button', ['url' => $adminUrl, 'label' => __('requests.mail.open_admin')])
@endsection
