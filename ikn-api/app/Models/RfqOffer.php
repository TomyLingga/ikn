<?php

namespace App\Models;

use App\Support\Money;
use Illuminate\Support\Carbon;

/**
 * Penawaran harga per putaran dari permintaan penawaran (RFQ, ASUMSI A-106). Admin menawar per baris produk; customer
 * menerima, menolak, atau membalas dengan harga satuan per baris; admin menerima balasan itu atau menawar lagi.
 * Putaran yang diterima dipakai checkout (harga terkunci) sampai valid_until; setelah order dibuat statusnya ordered.
 * Semua perubahan hanya lewat App\Services\Commerce\RfqOfferService.
 */
class RfqOffer extends Model
{
    public const STATUS_PROPOSED = 'proposed';
    public const STATUS_ACCEPTED = 'accepted';
    public const STATUS_REJECTED = 'rejected';
    public const STATUS_COUNTERED = 'countered';
    public const STATUS_SUPERSEDED = 'superseded';
    public const STATUS_EXPIRED = 'expired';
    public const STATUS_ORDERED = 'ordered';
    public const STATUSES = [
        self::STATUS_PROPOSED, self::STATUS_ACCEPTED, self::STATUS_REJECTED, self::STATUS_COUNTERED,
        self::STATUS_SUPERSEDED, self::STATUS_EXPIRED, self::STATUS_ORDERED,
    ];

    /** Putaran yang masih berjalan (paling banyak satu per RFQ, indeks unik parsial rfq_offers_one_open). */
    public const OPEN_STATUSES = [self::STATUS_PROPOSED, self::STATUS_ACCEPTED];

    public const BY_ADMIN = 'admin';
    public const BY_CUSTOMER = 'customer';

    protected $guarded = [];

    protected $casts = [
        'round' => 'integer',
        'valid_until' => 'datetime',
        'responded_at' => 'datetime',
        'accepted_at' => 'datetime',
        'ordered_at' => 'datetime',
    ];

    public function quoteRequest()
    {
        return $this->belongsTo(QuoteRequest::class);
    }

    public function lines()
    {
        return $this->hasMany(RfqOfferLine::class)->orderBy('sort_order')->orderBy('id');
    }

    public function category()
    {
        return $this->belongsTo(Category::class);
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }

    public function order()
    {
        return $this->hasOne(Order::class);
    }

    /**
     * Baris yang sudah dimuat dengan relasi induk terpasang (harga satuan butuh mata uang putaran, tanpa query per baris).
     *
     * @return \Illuminate\Support\Collection<int, RfqOfferLine>
     */
    public function offerLines()
    {
        $this->loadMissing('lines');
        foreach ($this->lines as $line) {
            $line->setRelation('offer', $this);
        }

        return $this->lines;
    }

    public function currencyCode(): string
    {
        return Money::normalizeCurrency($this->currency);
    }

    public function isByAdmin(): bool
    {
        return $this->proposed_by === self::BY_ADMIN;
    }

    public function isProposed(): bool
    {
        return $this->status === self::STATUS_PROPOSED;
    }

    public function isAccepted(): bool
    {
        return $this->status === self::STATUS_ACCEPTED;
    }

    public function isOpenStatus(): bool
    {
        return in_array($this->status, self::OPEN_STATUSES, true);
    }

    /** Status expired, atau masih terbuka (proposed/accepted) dengan valid_until lewat sebelum scheduler jalan. */
    public function isExpired(?Carbon $now = null): bool
    {
        if ($this->status === self::STATUS_EXPIRED) {
            return true;
        }

        return $this->isOpenStatus() && $this->valid_until !== null && $this->valid_until->lt($now ?? now());
    }

    /** Σ qty × harga satuan dalam satuan terkecil mata uang penawaran. */
    public function subtotalMinor(): int
    {
        return (int) $this->offerLines()->sum(fn (RfqOfferLine $line) => $line->lineTotalMinor());
    }

    /**
     * Harga satuan terkunci untuk OrderCalculator: product_id => harga satuan (satuan terkecil).
     *
     * @return array<int, int>
     */
    public function priceOverrides(): array
    {
        $out = [];
        foreach ($this->offerLines() as $line) {
            if ($line->product_id) {
                $out[(int) $line->product_id] = $line->unitPriceMinor();
            }
        }

        return $out;
    }

    /** Item keranjang untuk OrderCalculator/CheckoutService (dari baris penawaran, bukan dari klien). */
    public function checkoutItems(): array
    {
        return $this->offerLines()->map(fn (RfqOfferLine $line) => ['productId' => (int) $line->product_id, 'qty' => (int) $line->qty])->values()->all();
    }

    /** Snapshot yang disimpan di orders.rfq_offer_snapshot. */
    public function toOrderSnapshot(): array
    {
        $this->loadMissing('quoteRequest');

        return [
            'offerId' => $this->id,
            'round' => (int) $this->round,
            'rfqNumber' => $this->quoteRequest?->number,
            'currency' => $this->currencyCode(),
            'lines' => $this->offerLines()->map(fn (RfqOfferLine $line) => [
                'productId' => $line->product_id,
                'qty' => (int) $line->qty,
                'unitPrice' => $line->unitPriceMinor(),
            ])->values()->all(),
        ];
    }

    /** @param  bool  $forAdmin  nama admin pembuat hanya untuk panel admin */
    public function toSummary(bool $forAdmin = false): array
    {
        $this->loadMissing('lines');
        $creator = $forAdmin && $this->relationLoaded('creator') ? $this->creator : null;
        $order = $this->relationLoaded('order') ? $this->order : null;

        return [
            'id' => $this->id,
            'round' => (int) $this->round,
            'proposedBy' => $this->proposed_by,
            'currency' => $this->currencyCode(),
            'categoryId' => $this->category_id,
            'lines' => $this->offerLines()->map(fn (RfqOfferLine $line) => $line->toApi())->values()->all(),
            'subtotal' => $this->subtotalMinor(),
            'note' => $this->note,
            'responseNote' => $this->response_note,
            'validUntil' => optional($this->valid_until)->toApiString(),
            'status' => $this->status,
            'expired' => $this->isExpired(),
            'createdBy' => $creator ? ['id' => $creator->id, 'name' => $creator->name] : null,
            'createdAt' => optional($this->created_at)->toApiString(),
            'respondedAt' => optional($this->responded_at)->toApiString(),
            'acceptedAt' => optional($this->accepted_at)->toApiString(),
            'orderedAt' => optional($this->ordered_at)->toApiString(),
            'orderNumber' => $order?->number,
        ];
    }
}
