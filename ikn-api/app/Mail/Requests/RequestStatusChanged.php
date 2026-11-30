<?php

namespace App\Mail\Requests;

use App\Models\QuoteRequest;
use App\Models\RequestStatusHistory;
use App\Models\SampleRequest;

// Ke pemohon setiap status permintaan berubah: status baru, catatan, dan rincian (penanggung ongkir, kurir, resi).
class RequestStatusChanged extends RequestMailable
{
    public RequestStatusHistory $history;

    /** @param  QuoteRequest|SampleRequest  $request */
    public function __construct($request, RequestStatusHistory $history)
    {
        parent::__construct($request);
        $this->history = $history;
    }

    public function build(): self
    {
        $status = $this->trans('requests.status.'.$this->request->kind().'.'.$this->history->to_status);

        return $this->subject($this->trans('requests.mail.status.subject', ['number' => $this->request->number, 'status' => $status]))
            ->view('mail.requests.status-changed', $this->baseData(['history' => $this->history, 'statusLabel' => $status]));
    }
}
