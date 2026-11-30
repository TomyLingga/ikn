<?php

namespace App\Models\Concerns;

use App\Models\Product;
use App\Support\I18n;

// Baris produk permintaan RFQ/sampel: nama produk disimpan sebagai snapshot {id,en}; product_id null bila produk dihapus.
trait IsRequestItem
{
    public function initializeIsRequestItem(): void
    {
        $this->casts['product_name'] = 'array';
        $this->casts['quantity'] = 'decimal:2';
        $this->casts['sort_order'] = 'integer';
    }

    public function product()
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    public function quantityValue(): float
    {
        return (float) $this->quantity;
    }

    /** Jumlah dari pemohon; null untuk sampel baru (jumlah sampel ditentukan IKN, ASUMSI A-112). */
    public function requestedQuantity(): ?float
    {
        return $this->quantity === null ? null : (float) $this->quantity;
    }

    public function toApi(): array
    {
        return [
            'id' => $this->id,
            'productId' => $this->product_id,
            'productSlug' => $this->product_slug,
            'productName' => I18n::normalize($this->product_name),
            'quantity' => $this->requestedQuantity(),
            'unit' => $this->unit,
            'specNote' => $this->spec_note,
        ];
    }
}
