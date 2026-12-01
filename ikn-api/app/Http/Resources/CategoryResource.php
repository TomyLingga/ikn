<?php

namespace App\Http\Resources;

use Illuminate\Http\Resources\Json\JsonResource;

class CategoryResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'slug' => $this->slug,
            'name' => $this->name,
            'description' => $this->description,
            'image' => $this->whenLoaded('image', fn () => $this->image ? $this->image->toSummary() : null, null),
            'sortOrder' => $this->sort_order,
            'isActive' => $this->is_active,
            // Dokumen invoice per kategori (ASUMSI A-113) hanya untuk panel admin: pola nomor, format, penanda tangan, kop/kaki.
            $this->mergeWhen($request && $request->is('api/v1/admin/*'), fn () => [
                'invoiceNumberLocal' => $this->invoice_number_local,
                'invoiceNumberExport' => $this->invoice_number_export,
                'proformaNumberExport' => $this->proforma_number_export,
                'invoiceStyle' => $this->invoiceStyle(),
                'invoiceSignerName' => $this->invoice_signer_name,
                'invoiceSignerTitle' => $this->invoice_signer_title,
                'invoiceHeaderImage' => $this->invoice_header_media_id ? optional($this->invoiceHeader)->toSummary() : null,
                'invoiceFooterImage' => $this->invoice_footer_media_id ? optional($this->invoiceFooter)->toSummary() : null,
                'invoiceShowFooter' => (bool) ($this->invoice_show_footer ?? true),
            ]),
            'productCount' => $this->when($this->products_count !== null, (int) $this->products_count),
            'createdAt' => optional($this->created_at)->toApiString(),
            'updatedAt' => optional($this->updated_at)->toApiString(),
        ];
    }
}
