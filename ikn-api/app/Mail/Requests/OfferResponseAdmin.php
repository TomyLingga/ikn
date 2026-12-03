<?php

namespace App\Mail\Requests;

use App\Models\QuoteRequest;
use App\Models\RfqOffer;
use App\Models\User;
use App\Services\Requests\RequestNotifier;

// Ke admin bermodul orders saat pemohon menyetujui, menolak, atau membalas penawaran harga (ASUMSI A-106). Bahasa admin: id.
class OfferResponseAdmin extends RequestMailable
{
    public RfqOffer $offer;

    public string $event;

    /** Akun admin penerima; null = alamat polos dari pengaturan penerima (sapaan netral, bahasa id). */
    public ?User $admin;

    public function __construct(QuoteRequest $request, RfqOffer $offer, string $event, ?User $admin = null)
    {
        parent::__construct($request, 'id');
        $this->offer = $offer->withoutRelations(); // see RequestMailable: no relation cycles in the queued payload
        $this->event = $event;
        $this->admin = $admin;
    }

    public function build(): self
    {
        return $this->subject($this->trans('offers.mail.admin.subject.'.$this->event, ['number' => $this->request->number, 'company' => $this->request->company_name]))
            ->view('mail.requests.offer-response-admin', $this->baseData([
                'offer' => $this->offer,
                'event' => $this->event,
                'admin' => $this->admin,
                'adminUrl' => $this->frontendUrl(RequestNotifier::adminPath($this->request)),
            ]));
    }
}
