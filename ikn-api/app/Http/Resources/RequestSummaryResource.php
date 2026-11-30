<?php

namespace App\Http\Resources;

use App\Models\QuoteRequest;
use App\Models\SampleRequest;
use App\Models\SampleRequestItem;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Baris daftar permintaan RFQ/sampel (admin dan portal customer).
 *
 * @mixin QuoteRequest|SampleRequest
 */
class RequestSummaryResource extends JsonResource
{
    public function toArray($request): array
    {
        $items = $this->relationLoaded('items') ? $this->items : collect();

        $out = [
            'number' => $this->number,
            'kind' => $this->kind(),
            'status' => $this->status,
            'companyName' => $this->company_name,
            'businessType' => $this->business_type,
            'picName' => $this->pic_name,
            'picEmail' => $this->pic_email,
            'countryCode' => $this->company_address['countryCode'] ?? null,
            'city' => $this->company_address['city'] ?? null,
            'itemCount' => $items->count(),
            'items' => $items->map(fn ($item) => [
                'productName' => $item->product_name,
                'quantity' => $item->requestedQuantity(),
                'unit' => $item->unit,
            ] + ($item instanceof SampleRequestItem ? ['approvedQuantity' => $item->approvedQuantity(), 'approvedUnit' => $item->approved_unit] : []))->values(),
            'isGuest' => $this->user_id === null,
            'createdAt' => optional($this->created_at)->toApiString(),
            'statusChangedAt' => optional($this->status_changed_at)->toApiString(),
        ];

        if ($this->resource instanceof SampleRequest) {
            $out['shippingPayer'] = $this->shipping_payer;
        }

        return $out;
    }
}
