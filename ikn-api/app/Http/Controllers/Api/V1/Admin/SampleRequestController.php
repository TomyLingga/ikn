<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Api\V1\Admin\Concerns\ListsCustomerRequests;
use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Requests\Admin\UpdateSampleRequestStatusRequest;
use App\Http\Resources\RequestDetailResource;
use App\Models\SampleRequest;
use App\Services\Requests\SampleRequestService;
use Illuminate\Http\Request;

// Permintaan sampel di panel admin, modul orders (ASUMSI A-101).
class SampleRequestController extends ApiController
{
    use ListsCustomerRequests;

    public function index(Request $request)
    {
        return $this->listRequests($request, SampleRequest::class);
    }

    public function show(SampleRequest $sampleRequest)
    {
        return $this->data(RequestDetailResource::admin($sampleRequest->load(['items', 'histories.attachments', 'user'])));
    }

    public function updateStatus(UpdateSampleRequestStatusRequest $request, SampleRequest $sampleRequest, SampleRequestService $service)
    {
        $updated = $service->changeStatus($sampleRequest, $request->validated(), $request->user(), (array) $request->file('attachments', []));

        return $this->data(RequestDetailResource::admin($updated->load(['items', 'histories.attachments', 'user'])));
    }
}
