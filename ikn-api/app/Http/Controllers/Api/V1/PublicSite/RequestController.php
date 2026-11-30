<?php

namespace App\Http\Controllers\Api\V1\PublicSite;

use App\Exceptions\ApiException;
use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Requests\PublicSite\StoreQuoteRequestRequest;
use App\Http\Requests\PublicSite\StoreSampleRequestRequest;
use App\Http\Requests\PublicSite\TrackRequestRequest;
use App\Http\Resources\RequestDetailResource;
use App\Models\QuoteRequest;
use App\Models\User;
use App\Services\Requests\QuoteRequestService;
use App\Services\Requests\RequestStatusAttachments;
use App\Services\Requests\RequestTracker;
use App\Services\Requests\SampleRequestService;
use App\Support\PrivateFileResponse;
use Illuminate\Http\Request;

/**
 * Permintaan penawaran (RFQ) dan sampel dari situs publik (ASUMSI A-100, A-101): kirim sebagai tamu atau customer
 * login, lalu lacak lewat nomor + email atau token dari email. Customer login otomatis menjadi pemilik permintaannya.
 */
class RequestController extends ApiController
{
    /** GET /requests/config: pilihan jenis usaha + batas lampiran untuk formulir. */
    public function config()
    {
        $types = [];
        foreach ((array) config('requests.business_types', []) as $code => $label) {
            $types[] = ['code' => $code, 'label' => $label];
        }

        return $this->data([
            'businessTypes' => $types,
            'maxItems' => (int) config('requests.max_items', 20),
            'attachmentMimes' => config('requests.attachment_mimes'),
            'attachmentMaxKb' => (int) config('requests.attachment_max_kb'),
        ]);
    }

    public function storeQuote(StoreQuoteRequestRequest $request, QuoteRequestService $service)
    {
        $created = $service->submit($request->validated(), $this->customer(), $request->file('attachment'), $this->source($request));

        return $this->created($this->receipt($created), ['message' => __('requests.received', ['number' => $created->number])]);
    }

    public function storeSample(StoreSampleRequestRequest $request, SampleRequestService $service)
    {
        $created = $service->submit($request->validated(), $this->customer(), $this->source($request));

        return $this->created($this->receipt($created), ['message' => __('requests.received', ['number' => $created->number])]);
    }

    /** POST /requests/track {number, email}. Tidak cocok = 404. */
    public function track(TrackRequestRequest $request, RequestTracker $tracker)
    {
        $found = $tracker->byNumberAndEmail((string) $request->input('number'), (string) $request->input('email'));

        return $this->data(RequestDetailResource::requester($found, $found->tracking_token));
    }

    /** GET /requests/track/{token}: tautan dari email pemohon. */
    public function trackToken(string $token, RequestTracker $tracker)
    {
        $found = $tracker->byToken($token);

        return $this->data(RequestDetailResource::requester($found, $token));
    }

    /** GET /requests/track/{token}/attachment: lampiran RFQ untuk pemohon tanpa login. */
    public function attachment(string $token, RequestTracker $tracker)
    {
        $found = $tracker->byToken($token);
        $media = $found instanceof QuoteRequest ? $found->attachment : null;
        if (! $media) {
            throw ApiException::notFound(__('requests.no_attachment'));
        }

        return PrivateFileResponse::inline($media);
    }

    /**
     * GET /requests/track/{token}/files/{media}: lampiran perubahan status (mis. Delivery Order, ASUMSI A-112) untuk
     * pemohon tanpa login. Media yang bukan milik permintaan bertoken ini = 404.
     */
    public function statusFile(string $token, int $media, RequestTracker $tracker, RequestStatusAttachments $attachments)
    {
        $found = $tracker->byToken($token);
        $file = $attachments->forRequest($found, $media);
        if (! $file) {
            throw ApiException::notFound();
        }

        return PrivateFileResponse::inline($file);
    }

    private function receipt($created): array
    {
        return [
            'number' => $created->number,
            'kind' => $created->kind(),
            'status' => $created->status,
            'createdAt' => $created->created_at->toApiString(),
        ];
    }

    /** Customer login (sesi Sanctum) menjadi pemilik permintaan; admin atau tamu = null. */
    private function customer(): ?User
    {
        $user = auth('sanctum')->user();

        return $user instanceof User && $user->isCustomer() ? $user : null;
    }

    private function source(Request $request): array
    {
        return [
            'productSlug' => $request->input('productSlug'),
            'ip' => $request->ip(),
            'userAgent' => mb_substr((string) $request->userAgent(), 0, 255),
        ];
    }
}
