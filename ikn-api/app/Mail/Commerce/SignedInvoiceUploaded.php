<?php

namespace App\Mail\Commerce;

use App\Models\Order;

// Ke customer saat admin mengunggah scan invoice bertanda tangan (ASUMSI A-103); berkas diunduh dari halaman pesanan.
class SignedInvoiceUploaded extends OrderMailable
{
    public bool $replaced;

    public function __construct(Order $order, bool $replaced = false)
    {
        parent::__construct($order);
        $this->replaced = $replaced;
    }

    public function build(): self
    {
        $invoice = (string) ($this->order->invoice_number ?: $this->order->number);

        return $this->subject($this->trans('commerce.mail.signed_invoice.subject', ['invoice' => $invoice, 'number' => $this->order->number]))
            ->view('mail.commerce.signed-invoice', $this->baseData(['invoice' => $invoice, 'replaced' => $this->replaced]));
    }
}
