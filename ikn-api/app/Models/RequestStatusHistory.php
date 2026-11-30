<?php

namespace App\Models;

// Riwayat status permintaan RFQ/sampel: satu baris per perubahan (from_status null = permintaan dibuat).
class RequestStatusHistory extends Model
{
    public const ACTOR_ADMIN = 'admin';
    public const ACTOR_CUSTOMER = 'customer';
    public const ACTOR_GUEST = 'guest';
    public const ACTOR_SYSTEM = 'system';
    public const ACTOR_TYPES = [self::ACTOR_ADMIN, self::ACTOR_CUSTOMER, self::ACTOR_GUEST, self::ACTOR_SYSTEM];

    public const UPDATED_AT = null;

    protected $guarded = [];

    protected $casts = ['meta' => 'array', 'created_at' => 'datetime'];

    public function requestable()
    {
        return $this->morphTo();
    }

    public function actor()
    {
        return $this->belongsTo(User::class, 'actor_id')->withTrashed();
    }

    /**
     * Bentuk API. Pemohon tidak melihat nama admin (hanya "tim IKN" lewat actorType) agar nama staf tidak tersebar.
     */
    public function toApi(bool $forAdmin): array
    {
        return [
            'id' => $this->id,
            'fromStatus' => $this->from_status,
            'toStatus' => $this->to_status,
            'note' => $this->note,
            'actorType' => $this->actor_type,
            'actorName' => $forAdmin || $this->actor_type !== self::ACTOR_ADMIN ? $this->actor_name : null,
            'meta' => $this->meta,
            'createdAt' => optional($this->created_at)->toApiString(),
        ];
    }
}
