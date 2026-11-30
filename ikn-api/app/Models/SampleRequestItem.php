<?php

namespace App\Models;

use App\Models\Concerns\IsRequestItem;

/**
 * Baris sampel. Jumlah sampel ditentukan tim IKN saat menyetujui (approved_quantity + approved_unit, ASUMSI A-112);
 * `quantity` hanya terisi pada permintaan lama (jumlah yang diminta pemohon sebelum aturan itu).
 */
class SampleRequestItem extends Model
{
    use IsRequestItem {
        toApi as requestItemApi;
    }

    protected $fillable = [
        'sample_request_id', 'product_id', 'product_slug', 'product_name', 'quantity', 'unit', 'approved_quantity', 'approved_unit', 'spec_note', 'sort_order',
    ];

    protected $casts = ['approved_quantity' => 'decimal:2'];

    public function sampleRequest()
    {
        return $this->belongsTo(SampleRequest::class);
    }

    public function approvedQuantity(): ?float
    {
        return $this->approved_quantity === null ? null : (float) $this->approved_quantity;
    }

    public function toApi(): array
    {
        return $this->requestItemApi() + [
            'approvedQuantity' => $this->approvedQuantity(),
            'approvedUnit' => $this->approved_unit,
        ];
    }
}
