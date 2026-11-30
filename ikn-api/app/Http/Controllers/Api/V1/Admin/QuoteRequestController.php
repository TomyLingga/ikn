<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Api\V1\Admin\Concerns\ListsCustomerRequests;
use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Requests\Admin\UpdateQuoteRequestStatusRequest;
use App\Http\Resources\RequestDetailResource;
use App\Exceptions\ApiException;
use App\Models\QuoteRequest;
use App\Services\Commerce\RfqOfferService;
use App\Services\Requests\QuoteRequestService;
use Illuminate\Http\Request;

// Permintaan penawaran harga (RFQ) di panel admin, modul orders (ASUMSI A-100).
class QuoteRequestController extends ApiController
{
    use ListsCustomerRequests;

    public function index(Request $request)
    {
        return $this->listRequests($request, QuoteRequest::class);
    }

    public function show(QuoteRequest $quoteRequest)
    {
        return $this->data(RequestDetailResource::admin($quoteRequest->load(['items', 'histories.attachments', 'attachment', 'user'])));
    }

    public function updateStatus(UpdateQuoteRequestStatusRequest $request, QuoteRequest $quoteRequest, QuoteRequestService $service, RfqOfferService $offers)
    {
        $to = (string) $request->input('status');
        // Status penawaran (quoted/accepted/ordered) hanya lewat RfqOfferService (ASUMSI A-106); daftar manual dicek
        // pada baris terkunci di dalam transaksi workflow, bukan pada model route yang bisa sudah basi.
        $updated = $service->manualTransition($quoteRequest, $to, $request->user(), $request->input('note'), (array) $request->file('attachments', []));
        if (in_array($to, [QuoteRequest::STATUS_CLOSED, QuoteRequest::STATUS_CANCELLED], true)) {
            $offers->closeOpenOffers($updated, $request->user());
        }

        return $this->data(RequestDetailResource::admin($updated->load(['items', 'histories.attachments', 'attachment', 'user'])));
    }
}
