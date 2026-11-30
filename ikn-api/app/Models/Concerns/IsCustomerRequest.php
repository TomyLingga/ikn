<?php

namespace App\Models\Concerns;

use App\Models\RequestStatusHistory;
use App\Models\User;
use App\Support\Countries;
use Illuminate\Database\Eloquent\Builder;

/**
 * Bagian bersama permintaan RFQ dan sampel (ASUMSI A-100): blok perusahaan/PIC pemohon, nomor, token pelacakan,
 * riwayat status, dan tabel transisi. Model pemakai wajib punya konstanta STATUSES, TRANSITIONS, NUMBER_PREFIX,
 * MORPH dan KIND.
 *
 * @property string $number
 * @property string $status
 * @property string|null $tracking_token
 */
trait IsCustomerRequest
{
    public function initializeIsCustomerRequest(): void
    {
        $this->casts['company_address'] = 'array';
        $this->casts['source'] = 'array';
        $this->casts['status_changed_at'] = 'datetime';
        $this->hidden[] = 'tracking_token';
    }

    /** Alias tetap di request_status_histories.requestable_type (bukan nama kelas). */
    public function getMorphClass()
    {
        return static::MORPH;
    }

    public function getRouteKeyName()
    {
        return 'number';
    }

    public function setPicEmailAttribute(?string $value): void
    {
        $this->attributes['pic_email'] = $value === null ? null : strtolower(trim($value));
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function histories()
    {
        return $this->morphMany(RequestStatusHistory::class, 'requestable')->orderBy('created_at')->orderBy('id');
    }

    /** Status tujuan yang boleh dari status sekarang (tabel TRANSITIONS model). */
    public function allowedTransitions(): array
    {
        return static::TRANSITIONS[$this->status] ?? [];
    }

    public function canTransitionTo(string $status): bool
    {
        return in_array($status, $this->allowedTransitions(), true);
    }

    public function isFinal(): bool
    {
        return $this->allowedTransitions() === [];
    }

    public function scopeOwnedBy(Builder $query, User $user): Builder
    {
        return $query->where('user_id', $user->id);
    }

    /** Pencarian admin: nomor, perusahaan, PIC, email (ILIKE). */
    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        $term = trim((string) $term);
        if ($term === '') {
            return $query;
        }
        $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $term).'%';

        return $query->where(fn ($q) => $q->where('number', 'ILIKE', $like)
            ->orWhere('company_name', 'ILIKE', $like)
            ->orWhere('pic_name', 'ILIKE', $like)
            ->orWhere('pic_email', 'ILIKE', $like));
    }

    public function businessTypeLabel(?string $locale = null): string
    {
        if ($this->business_type === 'other' && $this->business_type_other) {
            return (string) $this->business_type_other;
        }
        $labels = config('requests.business_types.'.$this->business_type);

        return is_array($labels) ? (string) ($labels[$locale ?? app()->getLocale()] ?? $labels['id']) : (string) $this->business_type;
    }

    /** "Jl. ..., Kota Medan, Sumatera Utara, Indonesia" untuk email dan ringkasan. */
    public static function addressText(?array $address, ?string $locale = null): string
    {
        if (! $address) {
            return '-';
        }
        $country = Countries::name($address['countryCode'] ?? null);
        $parts = [
            $address['addressLine'] ?? null,
            $address['city'] ?? null,
            $address['province'] ?? null,
            $address['postalCode'] ?? null,
            $country ? ($country[$locale ?? app()->getLocale()] ?? $country['en']) : ($address['countryCode'] ?? null),
        ];

        return implode(', ', array_filter($parts, fn ($p) => $p !== null && $p !== ''));
    }

    public function preferredLocale(): string
    {
        return in_array($this->locale, User::LOCALES, true) ? $this->locale : 'id';
    }

    /** Tautan pelacakan bertoken di FE: FRONTEND_URL/permintaan?token=... (dikirim hanya ke email pemohon). */
    public function trackingUrl(): string
    {
        return rtrim((string) config('ikn.frontend_url'), '/').'/permintaan?token='.urlencode((string) $this->tracking_token);
    }

    public function kind(): string
    {
        return static::KIND;
    }
}
