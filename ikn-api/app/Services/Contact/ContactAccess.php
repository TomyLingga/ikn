<?php

namespace App\Services\Contact;

use App\Models\ContactCategory;
use App\Models\ContactMessage;
use App\Models\User;
use App\Services\Auth\ModuleAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Satu pintu hak buka pesan kontak per kategori (ASUMSI A-114). Aturan: kategori tanpa akun terpilih terbuka untuk
 * semua admin aktif bermodul messages; dengan akun terpilih, hanya akun itu (tetap wajib modul messages) dan super
 * admin. Dipakai daftar, detail, hitungan tab, badge sidebar, lonceng, dan penerima email cadangan.
 */
class ContactAccess
{
    public const MODULE = 'messages';

    public function __construct(private ModuleAccess $access)
    {
    }

    public function canOpen(User $user, ContactCategory $category): bool
    {
        if (! $this->access->allows($user, self::MODULE)) {
            return false;
        }
        if ($user->isSuperAdmin()) {
            return true;
        }
        $ids = $this->adminIds($category);

        return $ids === [] || in_array((int) $user->id, $ids, true);
    }

    public function canOpenMessage(User $user, ContactMessage $message): bool
    {
        $category = $message->category;

        // Pesan tanpa kategori tidak dibuat lagi; bila ada, hanya dibatasi modul.
        return $category ? $this->canOpen($user, $category) : $this->access->allows($user, self::MODULE);
    }

    /** Kategori yang boleh dibuka $user (untuk filter dan hitungan). Tanpa modul messages = tidak ada. */
    public function visibleCategories(User $user): Builder
    {
        $query = ContactCategory::query();
        if (! $this->access->allows($user, self::MODULE)) {
            return $query->whereRaw('1 = 0');
        }
        if ($user->isSuperAdmin()) {
            return $query;
        }

        return $query->where(function (Builder $q) use ($user) {
            $q->whereDoesntHave('admins')->orWhereHas('admins', fn (Builder $a) => $a->where('users.id', $user->id));
        });
    }

    /** Pesan yang boleh dibuka $user. */
    public function visibleMessages(User $user): Builder
    {
        $query = ContactMessage::query();
        if (! $this->access->allows($user, self::MODULE)) {
            return $query->whereRaw('1 = 0');
        }
        if ($user->isSuperAdmin()) {
            return $query;
        }

        return $query->where(function (Builder $q) use ($user) {
            $q->whereNull('category_id')->orWhereIn('category_id', $this->visibleCategories($user)->select('contact_categories.id'));
        });
    }

    /**
     * Admin aktif yang boleh membuka kategori: penerima lonceng dan email cadangan (daftar email kategori kosong).
     *
     * @return Collection<int, User>
     */
    public function adminsFor(ContactCategory $category): Collection
    {
        $ids = $this->adminIds($category);

        return $this->access->adminsWith(self::MODULE)
            ->filter(fn (User $user) => $user->isSuperAdmin() || $ids === [] || in_array((int) $user->id, $ids, true))
            ->values();
    }

    /** @return int[] */
    private function adminIds(ContactCategory $category): array
    {
        $admins = $category->relationLoaded('admins') ? $category->admins : $category->admins()->get(['users.id']);

        return $admins->map(fn (User $user) => (int) $user->id)->all();
    }
}
