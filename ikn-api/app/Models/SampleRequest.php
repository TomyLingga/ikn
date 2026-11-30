<?php

namespace App\Models;

use App\Models\Concerns\IsCustomerRequest;

/**
 * Permintaan sampel (ASUMSI A-101). Status hanya berubah lewat App\Services\Requests\SampleRequestService.
 * Menyetujui wajib memilih penanggung ongkir (ikn|customer); ongkir yang ditanggung pemohon dibayar di luar aplikasi.
 */
class SampleRequest extends Model
{
    use IsCustomerRequest;

    public const MORPH = 'sample_request';
    public const KIND = 'sample';
    public const NUMBER_PREFIX = 'SMP';

    public const STATUS_NEW = 'new';
    public const STATUS_APPROVED = 'approved';
    public const STATUS_REJECTED = 'rejected';
    public const STATUS_SHIPPED = 'shipped';
    public const STATUS_DELIVERED = 'delivered';
    public const STATUS_CANCELLED = 'cancelled';

    public const STATUSES = [
        self::STATUS_NEW, self::STATUS_APPROVED, self::STATUS_REJECTED, self::STATUS_SHIPPED, self::STATUS_DELIVERED, self::STATUS_CANCELLED,
    ];

    public const OPEN_STATUSES = [self::STATUS_NEW, self::STATUS_APPROVED, self::STATUS_SHIPPED];

    public const BADGE_STATUSES = [self::STATUS_NEW];

    public const TRANSITIONS = [
        self::STATUS_NEW => [self::STATUS_APPROVED, self::STATUS_REJECTED, self::STATUS_CANCELLED],
        self::STATUS_APPROVED => [self::STATUS_SHIPPED, self::STATUS_CANCELLED],
        self::STATUS_SHIPPED => [self::STATUS_DELIVERED],
    ];

    public const PAYER_IKN = 'ikn';
    public const PAYER_CUSTOMER = 'customer';
    public const PAYERS = [self::PAYER_IKN, self::PAYER_CUSTOMER];

    protected $fillable = [
        'number', 'status', 'user_id', 'locale', 'company_name', 'business_type', 'business_type_other', 'company_address',
        'pic_name', 'pic_phone', 'pic_email', 'remark', 'shipping_same_as_company', 'shipping_address', 'shipping_payer',
        'decision_note', 'courier', 'tracking_number', 'shipped_at', 'delivered_at', 'tracking_token', 'source', 'status_changed_at',
    ];

    protected $casts = [
        'shipping_same_as_company' => 'boolean',
        'shipping_address' => 'array',
        'shipped_at' => 'datetime',
        'delivered_at' => 'datetime',
    ];

    public function items()
    {
        return $this->hasMany(SampleRequestItem::class)->orderBy('sort_order')->orderBy('id');
    }
}
