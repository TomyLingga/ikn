<?php

namespace App\Http\Controllers\Api\V1\Customer;

use App\Exceptions\ApiException;
use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Requests\Customer\RespondRfqOfferRequest;
use App\Http\Resources\RequestDetailResource;
use App\Models\QuoteRequest;
use App\Models\RfqOffer;
use App\Services\Commerce\RfqOfferService;

/**
 * Jawaban customer atas penawaran harga RFQ (ASUMSI A-106): setujui, tolak (alasan), atau harga balasan per baris.
 * Hanya customer aktif yang email akunnya sama dengan email PIC; RFQ tamu dengan email itu ditautkan ke akunnya.
 * RFQ akun lain = 404. Mengembalikan RequestDetail mode pemohon.
 */
class RfqOfferController extends ApiController
{
    public function accept(RespondRfqOfferRequest $request, string $number, int $offer, RfqOfferService $offers)
    {
        [$rfq, $row] = $this->resolve($request, $number, $offer, $offers);
        $offers->customerAccept($rfq, $row, $request->user());

        return $this->data($this->detail($rfq));
    }

    public function reject(RespondRfqOfferRequest $request, string $number, int $offer, RfqOfferService $offers)
    {
        [$rfq, $row] = $this->resolve($request, $number, $offer, $offers);
        $offers->customerReject($rfq, $row, $request->user(), (string) $request->validated()['reason']);

        return $this->data($this->detail($rfq));
    }

    public function counter(RespondRfqOfferRequest $request, string $number, int $offer, RfqOfferService $offers)
    {
        [$rfq, $row] = $this->resolve($request, $number, $offer, $offers);
        $data = $request->validated();
        $offers->customerCounter($rfq, $row, $request->user(), $data['lines'], $data['note'] ?? null);

        return $this->data($this->detail($rfq));
    }

    /** @return array{0: QuoteRequest, 1: RfqOffer} */
    private function resolve(RespondRfqOfferRequest $request, string $number, int $offerId, RfqOfferService $offers): array
    {
        $rfq = $offers->customerRfq($request->user(), $number);
        $offer = RfqOffer::where('quote_request_id', $rfq->id)->whereKey($offerId)->first();
        if (! $offer) {
            throw ApiException::notFound(__('requests.not_found'));
        }

        return [$rfq, $offer];
    }

    private function detail(QuoteRequest $rfq): RequestDetailResource
    {
        return RequestDetailResource::requester($rfq->fresh(['items', 'histories', 'attachment']));
    }
}
