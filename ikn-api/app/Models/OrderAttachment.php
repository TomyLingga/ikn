<?php

namespace App\Models;

// Lampiran order dari admin (faktur pajak, surat jalan, dsb.), berkas di disk private (ASUMSI A-74).
// kind signed_invoice = scan invoice bertanda tangan, paling banyak satu per order (ASUMSI A-103).
class OrderAttachment extends Model
{
    public const KIND_GENERAL = 'general';
    public const KIND_SIGNED_INVOICE = 'signed_invoice';
    public const KINDS = [self::KIND_GENERAL, self::KIND_SIGNED_INVOICE];

    protected $fillable = ['order_id', 'media_id', 'kind', 'label', 'created_by'];

    public function isSignedInvoice(): bool
    {
        return $this->kind === self::KIND_SIGNED_INVOICE;
    }

    public function order()
    {
        return $this->belongsTo(Order::class);
    }

    public function media()
    {
        return $this->belongsTo(Media::class);
    }

    public function author()
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }

    public function toSummary(): array
    {
        $media = $this->relationLoaded('media') ? $this->media : $this->media()->first();

        return [
            'id' => $this->id,
            'kind' => $this->kind ?: self::KIND_GENERAL,
            'label' => $this->label ?: ($media->original_name ?? null),
            'file' => $media ? [
                'mediaId' => $media->id,
                'url' => $media->url(),
                'originalName' => $media->original_name,
                'mime' => $media->mime,
                'size' => (int) $media->size,
            ] : null,
            'at' => optional($this->created_at)->toApiString(),
            'actor' => $this->relationLoaded('author') && $this->author ? ['id' => $this->author->id, 'name' => $this->author->name] : null,
        ];
    }
}
