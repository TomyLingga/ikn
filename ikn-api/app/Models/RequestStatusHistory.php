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

    /** Berkas yang dilampirkan admin pada perubahan status ini (mis. Delivery Order, ASUMSI A-112). */
    public function attachments()
    {
        return $this->belongsToMany(Media::class, 'request_status_history_attachments', 'request_status_history_id', 'media_id')
            ->withPivot('sort_order')
            ->orderBy('request_status_history_attachments.sort_order')
            ->orderBy('request_status_history_attachments.id');
    }

    /**
     * Bentuk API. Pemohon tidak melihat nama admin (hanya "tim IKN" lewat actorType) agar nama staf tidak tersebar.
     * Lampiran: tamu yang membuka lewat token pelacakan mendapat URL bertoken; admin dan customer login memakai
     * GET /files/{media} (MediaPolicy).
     */
    public function toApi(bool $forAdmin, ?string $viaToken = null): array
    {
        $attachments = $this->relationLoaded('attachments') ? $this->attachments : $this->attachments()->get();

        return [
            'id' => $this->id,
            'fromStatus' => $this->from_status,
            'toStatus' => $this->to_status,
            'note' => $this->note,
            'actorType' => $this->actor_type,
            'actorName' => $forAdmin || $this->actor_type !== self::ACTOR_ADMIN ? $this->actor_name : null,
            'meta' => $this->meta,
            'attachments' => $attachments->map(fn (Media $media) => [
                'id' => $media->id,
                'url' => $viaToken !== null
                    ? url('/api/v1/requests/track/'.rawurlencode($viaToken).'/files/'.$media->id)
                    : $media->url(),
                'mime' => $media->mime,
                'size' => (int) $media->size,
                'originalName' => $media->original_name,
            ])->values()->all(),
            'createdAt' => optional($this->created_at)->toApiString(),
        ];
    }
}
