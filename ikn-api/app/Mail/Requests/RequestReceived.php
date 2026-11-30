<?php

namespace App\Mail\Requests;

// Ke pemohon setelah permintaan RFQ/sampel diterima: nomor + tautan pelacakan.
class RequestReceived extends RequestMailable
{
    public function build(): self
    {
        return $this->subject($this->trans('requests.mail.received.subject', ['kind' => $this->kindLabel(), 'number' => $this->request->number]))
            ->view('mail.requests.received', $this->baseData());
    }
}
