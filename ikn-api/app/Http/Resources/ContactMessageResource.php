<?php

namespace App\Http\Resources;

use Illuminate\Http\Resources\Json\JsonResource;

class ContactMessageResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type,
            // Kategori pesan (ASUMSI A-114): { id, slug, name {id,en} }.
            'category' => $this->relationLoaded('category') && $this->category ? $this->category->toSummary() : null,
            'name' => $this->name,
            'email' => $this->email,
            'phone' => $this->phone,
            'subject' => $this->subject,
            'message' => $this->message,
            'meta' => $this->meta,
            'readAt' => optional($this->read_at)->toApiString(),
            'status' => $this->status,
            'statusNote' => $this->status_note,
            'statusChangedAt' => optional($this->status_changed_at)->toApiString(),
            'statusChangedBy' => $this->relationLoaded('statusChanger') && $this->statusChanger
                ? ['id' => $this->statusChanger->id, 'name' => $this->statusChanger->name]
                : null,
            'createdAt' => optional($this->created_at)->toApiString(),
        ];
    }
}
