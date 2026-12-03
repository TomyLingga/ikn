<?php

namespace App\Models;

class ContactMessage extends Model
{
    public const TYPE_CONTACT = 'contact';
    public const TYPE_QUOTE = 'quote';
    public const TYPES = [self::TYPE_CONTACT, self::TYPE_QUOTE];

    // Status tindak lanjut (terpisah dari read_at): baru, sedang ditangani, selesai.
    public const STATUS_NEW = 'new';
    public const STATUS_IN_PROGRESS = 'in_progress';
    public const STATUS_DONE = 'done';
    public const STATUSES = [self::STATUS_NEW, self::STATUS_IN_PROGRESS, self::STATUS_DONE];

    protected $fillable = ['type', 'category_id', 'name', 'email', 'phone', 'subject', 'message', 'meta', 'read_at', 'status', 'status_note', 'status_changed_at', 'status_changed_by'];

    protected $casts = ['meta' => 'array', 'read_at' => 'datetime', 'status_changed_at' => 'datetime'];

    protected $attributes = ['status' => self::STATUS_NEW];

    protected static function booted(): void
    {
        // Setiap pesan punya kategori (ASUMSI A-114): tanpa kategori = kategori bawaan "Lainnya".
        static::creating(function (self $message) {
            if (! $message->category_id) {
                $message->category_id = ContactCategory::fallback()?->id;
            }
        });
    }

    public function setEmailAttribute(?string $value): void
    {
        $this->attributes['email'] = $value === null ? null : strtolower(trim($value));
    }

    public function category()
    {
        return $this->belongsTo(ContactCategory::class, 'category_id');
    }

    public function statusChanger()
    {
        return $this->belongsTo(User::class, 'status_changed_by')->withTrashed();
    }
}
