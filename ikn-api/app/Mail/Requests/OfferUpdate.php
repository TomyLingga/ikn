<?php

namespace App\Mail\Requests;

use App\Models\QuoteRequest;
use App\Models\RfqOffer;

// Ke pemohon RFQ: penawaran harga dikirim, direvisi, diperpanjang, harga balasan disetujui, atau kedaluwarsa (ASUMSI A-106).
class OfferUpdate extends RequestMailable
{
    public RfqOffer $offer;

    public string $event;

    public function __construct(QuoteRequest $request, RfqOffer $offer, string $event)
    {
        parent::__construct($request);
        $this->offer = $offer->withoutRelations(); // see RequestMailable: no relation cycles in the queued payload
        $this->event = $event;
    }

    public function build(): self
    {
        return $this->subject($this->trans('offers.mail.subject.'.$this->event, ['number' => $this->request->number]))
            ->view('mail.requests.offer-update', $this->baseData([
                'offer' => $this->offer,
                'event' => $this->event,
                'portalUrl' => $this->frontendUrl('/dashboard/permintaan/'.$this->request->number),
            ]));
    }
}
