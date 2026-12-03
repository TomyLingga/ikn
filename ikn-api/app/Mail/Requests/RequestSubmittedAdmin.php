<?php

namespace App\Mail\Requests;

use App\Models\QuoteRequest;
use App\Models\SampleRequest;
use App\Models\User;
use App\Services\Requests\RequestNotifier;

// Ke admin bermodul orders saat permintaan RFQ/sampel baru masuk. Bahasa admin: id.
class RequestSubmittedAdmin extends RequestMailable
{
    /** Akun admin penerima; null = alamat polos dari pengaturan penerima (sapaan netral, bahasa id). */
    public ?User $admin;

    /** @param  QuoteRequest|SampleRequest  $request */
    public function __construct($request, ?User $admin = null)
    {
        parent::__construct($request, 'id');
        $this->admin = $admin;
    }

    public function build(): self
    {
        return $this->subject($this->trans('requests.mail.admin.subject', ['kind' => $this->kindLabel(), 'number' => $this->request->number, 'company' => $this->request->company_name]))
            ->view('mail.requests.submitted-admin', $this->baseData([
                'admin' => $this->admin,
                'adminUrl' => $this->frontendUrl(RequestNotifier::adminPath($this->request)),
            ]));
    }
}
