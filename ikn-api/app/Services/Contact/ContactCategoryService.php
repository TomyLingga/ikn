<?php

namespace App\Services\Contact;

use App\Exceptions\ApiException;
use App\Models\ContactCategory;
use App\Models\ContactMessage;
use App\Models\User;
use App\Support\EmailList;
use App\Support\I18n;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Tulis kategori pesan kontak (ASUMSI A-114). Slug dibuat dari nama saat kategori dibuat dan tidak berubah lagi
 * (dipakai tautan `/kontak?category=<slug>`). Kategori bawaan tidak bisa dihapus atau dinonaktifkan; kategori yang
 * masih punya pesan hanya bisa dihapus setelah pesannya dipindahkan (`moveTo`).
 */
class ContactCategoryService
{
    /** @param  array  $data  hasil validasi ContactCategoryRequest (camelCase) */
    public function create(array $data): ContactCategory
    {
        return DB::transaction(function () use ($data) {
            $name = I18n::normalize($data['name']);
            $category = ContactCategory::create($this->attributes($data, null) + [
                'slug' => $this->uniqueSlug($name['id']),
                'is_default' => false,
            ]);
            $category->admins()->sync($this->adminIds($data));

            return $category;
        });
    }

    public function update(ContactCategory $category, array $data): ContactCategory
    {
        if ($category->is_default && array_key_exists('isActive', $data) && ! filter_var($data['isActive'], FILTER_VALIDATE_BOOLEAN)) {
            throw ValidationException::withMessages(['isActive' => [__('contact.category_default_inactive')]]);
        }

        return DB::transaction(function () use ($category, $data) {
            $category->update($this->attributes($data, $category));
            if (array_key_exists('adminIds', $data)) {
                $category->admins()->sync($this->adminIds($data));
            }

            return $category;
        });
    }

    /** @param  int|null  $moveTo  kategori tujuan pesan-pesannya; wajib bila kategori masih punya pesan */
    public function delete(ContactCategory $category, ?int $moveTo = null): void
    {
        if ($category->is_default) {
            throw ApiException::conflict('CONTACT_CATEGORY_DEFAULT', __('contact.category_default_delete'));
        }

        DB::transaction(function () use ($category, $moveTo) {
            // Kunci baris kategori agar pesan baru tidak masuk di antara hitung dan hapus.
            ContactCategory::whereKey($category->id)->lockForUpdate()->first();
            $count = ContactMessage::where('category_id', $category->id)->count();

            if ($count > 0) {
                if (! $moveTo) {
                    throw ApiException::conflict('CONTACT_CATEGORY_IN_USE', __('contact.category_in_use', ['count' => $count]), ['messageCount' => $count]);
                }
                if ($moveTo === (int) $category->id || ! ContactCategory::whereKey($moveTo)->exists()) {
                    throw ValidationException::withMessages(['moveTo' => [__('contact.category_move_same')]]);
                }
                ContactMessage::where('category_id', $category->id)->update(['category_id' => $moveTo]);
            }

            $category->delete();
        });
    }

    private function attributes(array $data, ?ContactCategory $existing): array
    {
        $out = [];
        if (array_key_exists('name', $data)) {
            $out['name'] = I18n::normalize($data['name']);
        }
        if (array_key_exists('helpText', $data)) {
            $out['help_text'] = I18n::normalize($data['helpText']);
        }
        if (array_key_exists('helpLinkLabel', $data)) {
            $out['help_link_label'] = I18n::normalize($data['helpLinkLabel']);
        }
        if (array_key_exists('helpUrl', $data)) {
            $url = trim((string) $data['helpUrl']);
            $out['help_url'] = $url !== '' ? $url : null;
        }
        if (array_key_exists('emails', $data)) {
            $out['emails'] = EmailList::tidy($data['emails']);
        }
        if (array_key_exists('isActive', $data)) {
            $out['is_active'] = filter_var($data['isActive'], FILTER_VALIDATE_BOOLEAN) || ($existing && $existing->is_default);
        }
        if (array_key_exists('sortOrder', $data) && $data['sortOrder'] !== null) {
            $out['sort_order'] = (int) $data['sortOrder'];
        } elseif (! $existing) {
            $out['sort_order'] = (int) ContactCategory::max('sort_order') + 1;
        }

        return $out;
    }

    /** @return int[] */
    private function adminIds(array $data): array
    {
        $ids = array_values(array_unique(array_map('intval', (array) ($data['adminIds'] ?? []))));

        // Super admin selalu bisa membuka semua kategori: tidak disimpan sebagai akun terpilih, agar akun yang naik
        // menjadi super admin tidak mengunci kategori dalam keadaan "terbatas" tanpa bisa dicabut dari form.
        return $ids ? User::whereIn('id', $ids)->where('role', '!=', User::ROLE_SUPER_ADMIN)->pluck('id')->map(fn ($id) => (int) $id)->all() : [];
    }

    private function uniqueSlug(string $name): string
    {
        $base = Str::limit(Str::slug($name) ?: 'kategori', 70, '');
        $candidate = $base;
        $i = 2;
        while (ContactCategory::where('slug', $candidate)->exists()) {
            $candidate = $base.'-'.$i++;
        }

        return $candidate;
    }
}
