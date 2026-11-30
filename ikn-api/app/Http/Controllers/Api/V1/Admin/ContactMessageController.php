<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Requests\Admin\UpdateContactMessageStatusRequest;
use App\Http\Resources\ContactMessageResource;
use App\Models\ContactMessage;
use Illuminate\Http\Request;

// Pesan kontak: daftar dengan tab status tindak lanjut (new|in_progress|done, meta.counts), tandai dibaca, ubah status.
class ContactMessageController extends ApiController
{
    public function index(Request $request)
    {
        $status = $request->query('status');

        $query = ContactMessage::query()->with('statusChanger')
            ->when($request->boolean('unread'), fn ($q) => $q->whereNull('read_at'))
            ->when($request->query('type'), fn ($q, $t) => $q->where('type', $t))
            ->when(in_array($status, ContactMessage::STATUSES, true), fn ($q) => $q->where('status', $status))
            ->orderByDesc('id');

        return $this->paginated($query->paginate($this->perPage(20)), ContactMessageResource::class, [
            'counts' => $this->statusCounts(ContactMessage::query(), ContactMessage::STATUSES),
        ]);
    }

    public function show(ContactMessage $contactMessage)
    {
        return $this->data(new ContactMessageResource($contactMessage->load('statusChanger')));
    }

    public function markRead(ContactMessage $contactMessage)
    {
        if (! $contactMessage->read_at) {
            $contactMessage->forceFill(['read_at' => now()])->save();
        }

        return $this->data(new ContactMessageResource($contactMessage->load('statusChanger')));
    }

    /** Status tindak lanjut + catatan internal. Mengubah status juga menandai pesan sudah dibaca. */
    public function updateStatus(UpdateContactMessageStatusRequest $request, ContactMessage $contactMessage)
    {
        $note = trim((string) $request->input('note', ''));
        $contactMessage->forceFill([
            'status' => $request->input('status'),
            'status_note' => $note !== '' ? $note : $contactMessage->status_note,
            'status_changed_at' => now(),
            'status_changed_by' => $request->user()->id,
            'read_at' => $contactMessage->read_at ?? now(),
        ])->save();

        return $this->data(new ContactMessageResource($contactMessage->fresh('statusChanger')));
    }
}
