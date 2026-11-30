<?php

namespace App\Http\Resources;

use App\Models\QuoteRequest;
use App\Models\SampleRequest;
use App\Models\User;
use App\Services\Commerce\RfqOfferService;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Detail permintaan RFQ/sampel. Mode admin menambah data akun, sumber, nama admin di riwayat, dan transisi yang boleh;
 * mode pemohon (halaman lacak/portal) menyembunyikannya. Lampiran untuk tamu dibuka lewat URL bertoken.
 *
 * @mixin QuoteRequest|SampleRequest
 */
class RequestDetailResource extends JsonResource
{
    private bool $forAdmin = false;

    /** Token pelacakan yang dipakai tamu membuka halaman ini (untuk URL lampiran tanpa login). */
    private ?string $viaToken = null;

    public static function admin($request): self
    {
        $resource = new self($request);
        $resource->forAdmin = true;

        return $resource;
    }

    public static function requester($request, ?string $viaToken = null): self
    {
        $resource = new self($request);
        $resource->viaToken = $viaToken;

        return $resource;
    }

    public function toArray($request): array
    {
        $this->resource->loadMissing(['items', 'histories.attachments']);

        $out = [
            'number' => $this->number,
            'kind' => $this->kind(),
            'status' => $this->status,
            'companyName' => $this->company_name,
            'businessType' => $this->business_type,
            'businessTypeOther' => $this->business_type_other,
            'businessTypeLabel' => [
                'id' => $this->businessTypeLabel('id'),
                'en' => $this->businessTypeLabel('en'),
            ],
            'companyAddress' => $this->company_address,
            'picName' => $this->pic_name,
            'picPhone' => $this->pic_phone,
            'picEmail' => $this->pic_email,
            'remark' => $this->remark,
            'items' => $this->items->map(fn ($item) => $item->toApi())->values(),
            'history' => $this->histories->map(fn ($row) => $row->toApi($this->forAdmin, $this->viaToken))->values(),
            'createdAt' => optional($this->created_at)->toApiString(),
            'statusChangedAt' => optional($this->status_changed_at)->toApiString(),
        ];

        if ($this->resource instanceof QuoteRequest) {
            $out['attachment'] = $this->attachmentSummary();
            $out += $this->offerBlock($request);
        }

        if ($this->resource instanceof SampleRequest) {
            $out += [
                'shippingSameAsCompany' => (bool) $this->shipping_same_as_company,
                'shippingAddress' => $this->shipping_address,
                'shippingPayer' => $this->shipping_payer,
                'decisionNote' => $this->decision_note,
                'courier' => $this->courier,
                'trackingNumber' => $this->tracking_number,
                'shippedAt' => optional($this->shipped_at)->toApiString(),
                'deliveredAt' => optional($this->delivered_at)->toApiString(),
            ];
        }

        if ($this->forAdmin) {
            $this->resource->loadMissing('user');
            $out += [
                'locale' => $this->locale,
                'user' => $this->user ? ['id' => $this->user->id, 'name' => $this->user->name, 'email' => $this->user->email] : null,
                'source' => $this->source,
                // RFQ: status penawaran hanya lewat RfqOfferService, jadi admin hanya melihat transisi manual (ASUMSI A-106).
                'allowedTransitions' => $this->resource instanceof QuoteRequest ? $this->resource->manualTransitions() : $this->allowedTransitions(),
            ];
        }

        return $out;
    }

    /**
     * Penawaran harga RFQ (ASUMSI A-106): semua putaran (terbaru dulu) + putaran terbuka. Admin: isian awal form
     * penawaran (offerDefaults). Pemohon: hak menjawab untuk viewer saat ini (offerAccess, sesi customer bila ada).
     */
    private function offerBlock($request): array
    {
        $offers = $this->resource->offers()->with(['lines', 'creator', 'order'])->get();
        $open = $offers->first(fn ($offer) => $offer->isOpenStatus());
        $service = app(RfqOfferService::class);

        $out = [
            'offers' => $offers->map(fn ($offer) => $offer->toSummary($this->forAdmin))->values()->all(),
            'activeOffer' => $open ? $open->toSummary($this->forAdmin) : null,
        ];

        if ($this->forAdmin) {
            $out['offerDefaults'] = $service->adminDefaults($this->resource);
        } else {
            $viewer = $request ? $request->user() : null;
            if (! $viewer) {
                try {
                    $viewer = auth('sanctum')->user();
                } catch (\Throwable $e) {
                    $viewer = null;
                }
            }
            $out['offerAccess'] = $service->accessFor($this->resource, $viewer instanceof User ? $viewer : null, $open);
        }

        return $out;
    }

    private function attachmentSummary(): ?array
    {
        if (! $this->attachment_media_id) {
            return null;
        }
        $this->resource->loadMissing('attachment');
        $media = $this->attachment;
        if (! $media) {
            return null;
        }

        // Tamu tanpa sesi: unduh lewat token pelacakan; admin/customer login: endpoint berkas ber-Policy.
        $url = $this->viaToken !== null
            ? url('/api/v1/requests/track/'.rawurlencode($this->viaToken).'/attachment')
            : $media->url();

        return [
            'id' => $media->id,
            'url' => $url,
            'mime' => $media->mime,
            'size' => $media->size,
            'originalName' => $media->original_name,
        ];
    }
}
