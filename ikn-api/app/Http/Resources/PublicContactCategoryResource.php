<?php

namespace App\Http\Resources;

use App\Support\I18n;
use Illuminate\Http\Resources\Json\JsonResource;

// Kategori pesan kontak untuk formulir publik (GET /content/contact-categories): tanpa email penerima dan akun admin.
class PublicContactCategoryResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'slug' => $this->slug,
            'name' => $this->name,
            'helpText' => I18n::isEmpty($this->help_text) ? null : $this->help_text,
            'helpUrl' => $this->help_url,
            'helpLinkLabel' => I18n::isEmpty($this->help_link_label) ? null : $this->help_link_label,
            'isDefault' => $this->is_default,
        ];
    }
}
