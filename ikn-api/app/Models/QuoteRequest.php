<?php

namespace App\Models;

use App\Models\Concerns\IsCustomerRequest;

/**
 * Permintaan penawaran harga (RFQ, ASUMSI A-100). Status hanya berubah lewat
 * App\Services\Requests\QuoteRequestService::transition() (satu pintu, menulis riwayat + notifikasi).
 *
 * Titik perluasan untuk penawaran harga: tambahkan status baru ke STATUSES dan TRANSITIONS (mis. quoted, accepted,
 * ordered), labelnya di lang requests.php `status.rfq.*` dan di FE lib/requests.ts, lalu panggil transition() dari
 * service penawaran. OPEN_STATUSES menentukan badge admin dan tab "Perlu diproses".
 * Status penawaran (quoted, accepted, ordered) ditambahkan agen penawaran harga (ASUMSI A-106).
 */
class QuoteRequest extends Model
{
    use IsCustomerRequest;

    public const MORPH = 'quote_request';
    public const KIND = 'rfq';
    public const NUMBER_PREFIX = 'RFQ';

    public const STATUS_NEW = 'new';
    public const STATUS_IN_PROGRESS = 'in_progress';
    // Penawaran harga (ASUMSI A-106): hanya diubah RfqOfferService, bukan lewat ubah status manual admin.
    public const STATUS_QUOTED = 'quoted';
    public const STATUS_ACCEPTED = 'accepted';
    public const STATUS_ORDERED = 'ordered';
    public const STATUS_CLOSED = 'closed';
    public const STATUS_CANCELLED = 'cancelled';

    public const STATUSES = [
        self::STATUS_NEW, self::STATUS_IN_PROGRESS, self::STATUS_QUOTED, self::STATUS_ACCEPTED, self::STATUS_ORDERED,
        self::STATUS_CLOSED, self::STATUS_CANCELLED,
    ];

    /** Status yang masih menunggu tindakan admin (balasan/penolakan customer mengembalikan RFQ ke in_progress). */
    public const OPEN_STATUSES = [self::STATUS_NEW, self::STATUS_IN_PROGRESS];

    /** Badge sidebar admin: permintaan yang belum disentuh (dasar; RFQ in_progress dihitung lewat scopeNeedsAdminAction). */
    public const BADGE_STATUSES = [self::STATUS_NEW];

    /**
     * Status putaran terakhir (format "status/proposed_by") yang membuat RFQ in_progress menunggu admin: balasan harga
     * customer yang belum dijawab, penolakan customer, atau penawaran kedaluwarsa.
     */
    public const ADMIN_TURN_ROUNDS = ['proposed/customer', 'rejected/admin', 'rejected/customer', 'expired/admin', 'expired/customer', 'countered/admin', 'countered/customer'];

    /** Admin boleh mengirim penawaran harga saat RFQ berstatus ini (RfqOfferService::adminPropose). */
    public const OFFERABLE_STATUSES = [self::STATUS_NEW, self::STATUS_IN_PROGRESS, self::STATUS_QUOTED, self::STATUS_ACCEPTED, self::STATUS_ORDERED];

    /** Status yang boleh dipilih admin lewat PUT /admin/quote-requests/{n}/status; sisanya mengikuti peristiwa penawaran. */
    public const MANUAL_STATUSES = [self::STATUS_IN_PROGRESS, self::STATUS_CLOSED, self::STATUS_CANCELLED];

    /** from => [to...]; status tanpa entri = final. */
    public const TRANSITIONS = [
        self::STATUS_NEW => [self::STATUS_IN_PROGRESS, self::STATUS_QUOTED, self::STATUS_CLOSED, self::STATUS_CANCELLED],
        self::STATUS_IN_PROGRESS => [self::STATUS_QUOTED, self::STATUS_ACCEPTED, self::STATUS_CLOSED, self::STATUS_CANCELLED],
        self::STATUS_QUOTED => [self::STATUS_IN_PROGRESS, self::STATUS_ACCEPTED, self::STATUS_CLOSED, self::STATUS_CANCELLED],
        self::STATUS_ACCEPTED => [self::STATUS_ORDERED, self::STATUS_IN_PROGRESS, self::STATUS_QUOTED, self::STATUS_CLOSED, self::STATUS_CANCELLED],
        self::STATUS_ORDERED => [self::STATUS_QUOTED, self::STATUS_CLOSED],
    ];

    protected $fillable = [
        'number', 'status', 'user_id', 'locale', 'company_name', 'business_type', 'business_type_other', 'company_address',
        'pic_name', 'pic_phone', 'pic_email', 'remark', 'attachment_media_id', 'tracking_token', 'source', 'status_changed_at',
    ];

    public function items()
    {
        return $this->hasMany(QuoteRequestItem::class)->orderBy('sort_order')->orderBy('id');
    }

    public function attachment()
    {
        return $this->belongsTo(Media::class, 'attachment_media_id');
    }

    /** Putaran penawaran harga (ASUMSI A-106), terbaru dulu. */
    public function offers()
    {
        return $this->hasMany(RfqOffer::class)->orderByDesc('round')->orderByDesc('id');
    }

    /**
     * Status tujuan yang boleh dipilih admin secara manual. Selama ada penawaran berjalan (quoted/accepted) admin hanya
     * bisa menutup atau membatalkan; status penawaran lain mengikuti RfqOfferService.
     */
    public function manualTransitions(): array
    {
        $allowed = array_values(array_intersect($this->allowedTransitions(), self::MANUAL_STATUSES));
        if (in_array($this->status, [self::STATUS_QUOTED, self::STATUS_ACCEPTED], true)) {
            $allowed = array_values(array_diff($allowed, [self::STATUS_IN_PROGRESS]));
        }

        return $allowed;
    }

    /**
     * Badge admin (satu query, subquery berkorelasi memakai indeks unik quote_request_id+round): RFQ new, plus RFQ
     * in_progress yang belum punya putaran penawaran atau yang putaran terakhirnya dibalas/ditolak customer atau
     * kedaluwarsa. RFQ quoted/accepted menunggu customer, jadi tidak dihitung.
     */
    public function scopeNeedsAdminAction($query)
    {
        $latest = '(select o.status || \'/\' || o.proposed_by from rfq_offers o where o.quote_request_id = quote_requests.id order by o.round desc, o.id desc limit 1)';

        return $query->where(function ($q) use ($latest) {
            $q->whereIn('status', self::BADGE_STATUSES)
                ->orWhere(function ($q) use ($latest) {
                    $q->where('status', self::STATUS_IN_PROGRESS)->where(function ($q) use ($latest) {
                        $q->whereRaw($latest.' is null')
                            ->orWhereRaw($latest.' in ('.implode(', ', array_fill(0, count(self::ADMIN_TURN_ROUNDS), '?')).')', self::ADMIN_TURN_ROUNDS);
                    });
                });
        });
    }

    public function acceptsOffers(): bool
    {
        return in_array($this->status, self::OFFERABLE_STATUSES, true);
    }

    /** Email PIC sama dengan email akun (keputusan pemilik 2026-11-30: menerima + checkout wajib akun email sama). */
    public function matchesEmail(?User $user): bool
    {
        return $user !== null && strtolower(trim((string) $user->email)) === (string) $this->pic_email;
    }
}
