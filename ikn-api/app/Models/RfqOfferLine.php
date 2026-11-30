<?php

namespace App\Models;

use App\Support\I18n;
use App\Support\Money;

// Baris penawaran harga RFQ (ASUMSI A-106): produk (snapshot nama/kode/kategori), qty bulat, harga satuan decimal satuan mayor.
class RfqOfferLine extends Model
{
    protected $guarded = [];

    protected $casts = [
        'product_snapshot' => 'array',
        'qty' => 'integer',
        'sort_order' => 'integer',
    ];

    public function offer()
    {
        return $this->belongsTo(RfqOffer::class, 'rfq_offer_id');
    }

    public function product()
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    public function unitPriceMinor(): int
    {
        return (int) Money::toMinor($this->unit_price, $this->currencyFromParent());
    }

    public function lineTotalMinor(): int
    {
        return $this->unitPriceMinor() * (int) $this->qty;
    }

    public function toApi(): array
    {
        $snapshot = is_array($this->product_snapshot) ? $this->product_snapshot : [];

        return [
            'id' => $this->id,
            'productId' => $this->product_id,
            'productSlug' => $snapshot['slug'] ?? null,
            'productCode' => $snapshot['code'] ?? null,
            'productName' => I18n::normalize($snapshot['name'] ?? null),
            'unit' => $snapshot['unit'] ?? null,
            'categoryId' => $snapshot['categoryId'] ?? null,
            'qty' => (int) $this->qty,
            'unitPrice' => $this->unitPriceMinor(),
            'lineTotal' => $this->lineTotalMinor(),
            'note' => $this->note,
        ];
    }

    /** Mata uang dari putaran induk (baris tidak menyimpan mata uang sendiri). */
    private function currencyFromParent(): string
    {
        if (! $this->relationLoaded('offer')) {
            $this->setRelation('offer', RfqOffer::find($this->rfq_offer_id));
        }

        return $this->offer ? $this->offer->currencyCode() : Money::CURRENCY_IDR;
    }
}
