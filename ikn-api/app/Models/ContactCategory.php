<?php

namespace App\Models;

use App\Support\HasTranslations;

/**
 * Kategori pesan kontak (ASUMSI A-114), dikelola admin modul settings. `emails` = penerima email pesan baru di
 * kategori ini (kosong = admin yang boleh membukanya); `admins` = akun yang boleh membuka (kosong = semua admin
 * aktif bermodul messages). Siapa yang boleh membuka hanya diputuskan App\Services\Contact\ContactAccess.
 */
class ContactCategory extends Model
{
    use HasTranslations;

    /** Kategori tujuan `/kontak?type=quote` dan pesan lama bertipe quote. */
    public const SLUG_QUOTE = 'penawaran-harga';

    public const MAX_EMAILS = 10;

    protected $fillable = ['slug', 'name', 'help_text', 'help_url', 'help_link_label', 'emails', 'is_active', 'is_default', 'sort_order'];

    protected $translatable = ['name', 'help_text', 'help_link_label'];

    protected $casts = ['emails' => 'array', 'is_active' => 'boolean', 'is_default' => 'boolean', 'sort_order' => 'integer'];

    protected $attributes = ['emails' => '[]', 'is_active' => true, 'is_default' => false];

    /**
     * Akun yang boleh membuka kategori. Akun terhapus (soft delete) tetap dihitung: pembatasan tidak boleh
     * terbuka sendiri hanya karena akun terpilihnya dihapus.
     */
    public function admins()
    {
        return $this->belongsToMany(User::class, 'contact_category_admins', 'contact_category_id', 'user_id')->withTrashed();
    }

    public function messages()
    {
        return $this->hasMany(ContactMessage::class, 'category_id');
    }

    public function scopeOrdered($query)
    {
        return $query->orderBy('sort_order')->orderBy('id');
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    /** Kategori bawaan ("Lainnya"): tujuan pesan tanpa kategori, tidak bisa dihapus atau dinonaktifkan. */
    public static function fallback(): ?self
    {
        return self::query()->where('is_default', true)->orderBy('id')->first();
    }

    /** @return string[] alamat penerima, sudah dinormalkan saat disimpan */
    public function emailList(): array
    {
        return array_values(array_filter((array) $this->emails, fn ($email) => is_string($email) && $email !== ''));
    }

    /** Ringkasan untuk resource pesan dan daftar pilihan. */
    public function toSummary(): array
    {
        return ['id' => $this->id, 'slug' => $this->slug, 'name' => $this->name];
    }
}
