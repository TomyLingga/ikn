<?php

namespace App\Models;

use App\Services\Commerce\DocumentNumberTemplate;
use App\Support\HasTranslations;

class Category extends Model
{
    use HasTranslations;

    /** Format invoice lokal (ASUMSI A-113): sp = Surat Pesanan (barang karet), contract = kontrak (Resiprene). */
    public const INVOICE_STYLE_SP = 'sp';
    public const INVOICE_STYLE_CONTRACT = 'contract';
    public const INVOICE_STYLES = [self::INVOICE_STYLE_SP, self::INVOICE_STYLE_CONTRACT];

    /** Kolom pola nomor dokumen ↔ jenis dokumen. */
    public const NUMBER_TEMPLATE_COLUMNS = [
        'local' => 'invoice_number_local',
        'export' => 'invoice_number_export',
        'proforma' => 'proforma_number_export',
    ];

    // invoice_prefix (A-102) tidak lagi dipakai aplikasi maupun API: hanya sumber migrasi data 2026_12_01_000220 (ASUMSI A-113).
    protected $fillable = [
        'slug', 'name', 'description', 'image_media_id', 'sort_order', 'is_active', 'invoice_prefix',
        'invoice_number_local', 'invoice_number_export', 'proforma_number_export', 'invoice_style',
        'invoice_signer_name', 'invoice_signer_title', 'invoice_header_media_id', 'invoice_footer_media_id', 'invoice_show_footer',
    ];

    protected $translatable = ['name', 'description'];

    protected $casts = ['is_active' => 'boolean', 'sort_order' => 'integer', 'invoice_show_footer' => 'boolean'];

    public function products()
    {
        return $this->hasMany(Product::class);
    }

    public function image()
    {
        return $this->belongsTo(Media::class, 'image_media_id');
    }

    public function invoiceHeader()
    {
        return $this->belongsTo(Media::class, 'invoice_header_media_id');
    }

    public function invoiceFooter()
    {
        return $this->belongsTo(Media::class, 'invoice_footer_media_id');
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    /**
     * Pola nomor yang berlaku per jenis dokumen (local|export|proforma); pola kosong diturunkan dari prefix cadangan
     * (setting commerce invoice_prefix) lewat DocumentNumberTemplate::fromPrefix.
     *
     * @return array{local: string, export: string, proforma: string}
     */
    public function numberTemplates(string $fallbackPrefix): array
    {
        $fallback = DocumentNumberTemplate::fromPrefix($fallbackPrefix);
        $out = [];
        foreach (self::NUMBER_TEMPLATE_COLUMNS as $kind => $column) {
            $value = trim((string) $this->{$column});
            $out[$kind] = $value !== '' && DocumentNumberTemplate::error($value) === null ? $value : $fallback[$kind];
        }

        return $out;
    }

    public function invoiceStyle(): string
    {
        return in_array($this->invoice_style, self::INVOICE_STYLES, true) ? $this->invoice_style : self::INVOICE_STYLE_SP;
    }

    /** Bentuk ringkas untuk disematkan di produk (kontrak bagian 6). */
    public function toSummary(): array
    {
        return ['id' => $this->id, 'slug' => $this->slug, 'name' => $this->name];
    }
}
