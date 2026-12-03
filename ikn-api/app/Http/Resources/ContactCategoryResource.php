<?php

namespace App\Http\Resources;

use App\Models\User;
use App\Services\Auth\ModuleAccess;
use App\Services\Contact\ContactAccess;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Kategori pesan kontak untuk admin modul settings: termasuk email penerima dan akun yang boleh membuka.
 * `admins[].eligible` = akun masih aktif dan punya modul messages (akun yang tidak lagi memenuhi tetap tercatat,
 * tetapi tidak bisa membuka). Jalur publik memakai PublicContactCategoryResource (tanpa email dan akun).
 */
class ContactCategoryResource extends JsonResource
{
    public function toArray($request): array
    {
        $access = app(ModuleAccess::class);

        return [
            'id' => $this->id,
            'slug' => $this->slug,
            'name' => $this->name,
            'helpText' => $this->help_text,
            'helpUrl' => $this->help_url,
            'helpLinkLabel' => $this->help_link_label,
            'emails' => $this->emailList(),
            'admins' => $this->relationLoaded('admins')
                ? $this->admins->map(fn (User $user) => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'eligible' => ! $user->trashed() && $access->allows($user, ContactAccess::MODULE),
                ])->values()->all()
                : [],
            'isActive' => $this->is_active,
            'isDefault' => $this->is_default,
            'sortOrder' => $this->sort_order,
            'messageCount' => $this->messages_count ?? null,
        ];
    }
}
