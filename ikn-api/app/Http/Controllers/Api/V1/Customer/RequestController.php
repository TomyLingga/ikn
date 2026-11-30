<?php

namespace App\Http\Controllers\Api\V1\Customer;

use App\Exceptions\ApiException;
use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Resources\RequestDetailResource;
use App\Http\Resources\RequestSummaryResource;
use App\Models\QuoteRequest;
use App\Models\SampleRequest;
use App\Services\Requests\RequesterData;
use App\Services\Requests\RequestTracker;
use Illuminate\Http\Request;

/**
 * Portal customer "Permintaan saya" (ASUMSI A-100): RFQ dan sampel milik akun (termasuk permintaan tamu yang
 * ditautkan lewat email terverifikasi), plus isian awal formulir dari profil dan alamat utama.
 */
class RequestController extends ApiController
{
    public function prefill(Request $request, RequesterData $requester)
    {
        return $this->data($requester->prefill($request->user()));
    }

    /** GET /customer/requests?kind=rfq|sample: gabungan, terbaru dulu. */
    public function index(Request $request)
    {
        $user = $request->user();
        $kind = $request->query('kind');
        $rows = collect();

        if ($kind !== SampleRequest::KIND) {
            $rows = $rows->concat(QuoteRequest::with('items')->ownedBy($user)->latest('id')->limit(200)->get());
        }
        if ($kind !== QuoteRequest::KIND) {
            $rows = $rows->concat(SampleRequest::with('items')->ownedBy($user)->latest('id')->limit(200)->get());
        }

        return $this->data(RequestSummaryResource::collection($rows->sortByDesc('created_at')->values()));
    }

    public function show(Request $request, string $number)
    {
        $class = RequestTracker::modelForNumber($number);
        $found = $class ? $class::ownedBy($request->user())->where('number', strtoupper($number))->first() : null;
        if (! $found) {
            throw ApiException::notFound(__('requests.not_found'));
        }

        return $this->data(RequestDetailResource::requester($found));
    }
}
