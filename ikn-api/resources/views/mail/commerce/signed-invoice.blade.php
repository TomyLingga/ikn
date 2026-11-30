@extends('mail.layout', ['title' => __('commerce.mail.signed_invoice.subject', ['invoice' => $invoice, 'number' => $order->number])])

@section('content')
    <p style="margin:0 0 16px;">{{ __('account.mail.greeting', ['name' => $order->customerPic() ?: $order->customerName()]) }}</p>
    <p style="margin:0 0 16px;">{{ __($replaced ? 'commerce.mail.signed_invoice.intro_replaced' : 'commerce.mail.signed_invoice.intro', ['invoice' => $invoice]) }}</p>
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:16px 0;border-collapse:collapse;font-size:14px;">
        <tr>
            <td style="padding:6px 0;color:#6b7280;width:45%;">{{ __('commerce.mail.order_label') }}</td>
            <td style="padding:6px 0;font-weight:bold;">{{ $order->number }}</td>
        </tr>
        <tr>
            <td style="padding:6px 0;color:#6b7280;">{{ __('commerce.mail.signed_invoice.invoice_label') }}</td>
            <td style="padding:6px 0;">{{ $invoice }}</td>
        </tr>
    </table>
    @include('mail.partials.button', ['url' => $url, 'label' => __('commerce.mail.view_order')])
@endsection
