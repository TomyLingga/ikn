<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Requests\Admin\RfqOfferRequest;
use App\Http\Requests\Admin\RfqOfferValidityRequest;
use App\Http\Resources\RequestDetailResource;
use App\Models\QuoteRequest;
use App\Models\RfqOffer;
use App\Services\Commerce\RfqOfferService;

/**
 * Penawaran harga RFQ sisi admin (ASUMSI A-106), modul orders, dicatat middleware audit. Semua aksi mengembalikan
 * RequestDetail mode admin agar FE menyegarkan kartu penawaran, riwayat, dan status.
 */
class RfqOfferController extends ApiController
{
    /** Penawaran baru (pertama, revisi, atau jawaban atas harga balasan). */
    public function store(RfqOfferRequest $request, QuoteRequest $quoteRequest, RfqOfferService $offers)
    {
        $data = $request->validated();
        $offers->adminPropose($quoteRequest, $request->user(), $request->lines(), $data['currency'] ?? null, $request->validUntil(), $data['note'] ?? null);

        return $this->created($this->detail($quoteRequest));
    }

    public function extend(RfqOfferValidityRequest $request, QuoteRequest $quoteRequest, RfqOffer $offer, RfqOfferService $offers)
    {
        $offers->adminExtend($quoteRequest, $offer, $request->validUntil(), $request->user());

        return $this->data($this->detail($quoteRequest));
    }

    /** Terima harga balasan customer; putaran itu menjadi accepted dan bisa di-checkout customer. */
    public function accept(RfqOfferValidityRequest $request, QuoteRequest $quoteRequest, RfqOffer $offer, RfqOfferService $offers)
    {
        $offers->adminAcceptCounter($quoteRequest, $offer, $request->user(), $request->validUntil());

        return $this->data($this->detail($quoteRequest));
    }

    private function detail(QuoteRequest $quoteRequest): RequestDetailResource
    {
        return RequestDetailResource::admin($quoteRequest->fresh(['items', 'histories', 'attachment', 'user']));
    }
}
