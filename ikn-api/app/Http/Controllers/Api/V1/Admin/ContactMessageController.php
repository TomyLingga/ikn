<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Exceptions\ApiException;
use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Requests\Admin\UpdateContactMessageStatusRequest;
use App\Http\Resources\ContactMessageResource;
use App\Models\ContactCategory;
use App\Models\ContactMessage;
use App\Models\User;
use App\Services\Contact\ContactAccess;
use App\Services\Requests\RequestNotifier;
use Illuminate\Http\Request;

/**
 * Pesan kontak: daftar dengan tab status tindak lanjut (new|in_progress|done, meta.counts), tandai dibaca, ubah
 * status, pindah kategori. Semua aksi hanya mencakup kategori yang boleh dibuka akun ini (ContactAccess, ASUMSI A-114);
 * pesan di kategori lain menjawab 404.
 */
class ContactMessageController extends ApiController
{
    public function __construct(private ContactAccess $access)
    {
    }

    public function index(Request $request)
    {
        $user = $request->user();
        $status = $request->query('status');
        $categoryId = (int) $request->query('categoryId');

        $scope = fn () => $this->access->visibleMessages($user)->when($categoryId > 0, fn ($q) => $q->where('category_id', $categoryId));

        $query = $scope()->with(['statusChanger', 'category'])
            ->when($request->boolean('unread'), fn ($q) => $q->whereNull('read_at'))
            ->when($request->query('type'), fn ($q, $t) => $q->where('type', $t))
            ->when(in_array($status, ContactMessage::STATUSES, true), fn ($q) => $q->where('status', $status))
            ->orderByDesc('id');

        return $this->paginated($query->paginate($this->perPage(20)), ContactMessageResource::class, [
            // Angka tab mengikuti kategori yang boleh dibuka dan filter kategori yang sedang dipilih.
            'counts' => $this->statusCounts($scope(), ContactMessage::STATUSES),
        ]);
    }

    /** Kategori untuk filter dan pilihan "pindahkan": semua kategori, dengan penanda mana yang boleh dibuka akun ini. */
    public function categories(Request $request)
    {
        $user = $request->user();
        $openIds = $this->access->visibleCategories($user)->pluck('contact_categories.id')->all();

        return $this->data(ContactCategory::query()->ordered()->get()->map(fn (ContactCategory $category) => $category->toSummary() + [
            'isActive' => $category->is_active,
            'isDefault' => $category->is_default,
            'canOpen' => in_array($category->id, $openIds, true),
        ])->all());
    }

    public function show(Request $request, ContactMessage $contactMessage)
    {
        $this->guard($request->user(), $contactMessage);

        return $this->data(new ContactMessageResource($contactMessage->load(['statusChanger', 'category'])));
    }

    public function markRead(Request $request, ContactMessage $contactMessage)
    {
        $this->guard($request->user(), $contactMessage);

        if (! $contactMessage->read_at) {
            $contactMessage->forceFill(['read_at' => now()])->save();
        }

        return $this->data(new ContactMessageResource($contactMessage->load(['statusChanger', 'category'])));
    }

    /**
     * Status tindak lanjut + catatan internal. Mengubah status juga menandai pesan sudah dibaca. Dengan `categoryId`
     * berbeda, pesan pindah kategori: statusnya kembali `new` dan belum dibaca untuk tim barunya (status yang dikirim
     * diabaikan), dan tim itu diberi tahu (lonceng + email).
     */
    public function updateStatus(UpdateContactMessageStatusRequest $request, ContactMessage $contactMessage, RequestNotifier $notifier)
    {
        $user = $request->user();
        $this->guard($user, $contactMessage);

        $target = $this->moveTarget($request->input('categoryId'), $contactMessage);
        $note = trim((string) $request->input('note', ''));

        $contactMessage->forceFill([
            // Pesan yang pindah kategori selalu kembali "baru" agar masuk tab Baru dan badge tim tujuannya.
            'status' => $target ? ContactMessage::STATUS_NEW : $request->input('status'),
            'status_note' => $note !== '' ? $note : $contactMessage->status_note,
            'status_changed_at' => now(),
            'status_changed_by' => $user->id,
            'read_at' => $target ? null : ($contactMessage->read_at ?? now()),
        ] + ($target ? ['category_id' => $target->id] : []))->save();

        $contactMessage = $contactMessage->fresh(['statusChanger', 'category']);
        if ($target) {
            $notifier->contactMoved($contactMessage, $user);
        }

        return $this->data(
            (new ContactMessageResource($contactMessage))->resolve() + ['moved' => (bool) $target, 'canOpen' => $this->access->canOpenMessage($user, $contactMessage)]
        );
    }

    /** Pesan di kategori yang tidak boleh dibuka akun ini dianggap tidak ada (404, bukan 403). */
    private function guard(User $user, ContactMessage $message): void
    {
        if (! $this->access->canOpenMessage($user, $message)) {
            throw ApiException::notFound();
        }
    }

    /** Kategori tujuan pemindahan, atau null bila tidak pindah. Tujuan harus aktif. */
    private function moveTarget($categoryId, ContactMessage $message): ?ContactCategory
    {
        $categoryId = (int) $categoryId;
        if ($categoryId <= 0 || $categoryId === (int) $message->category_id) {
            return null;
        }
        $target = ContactCategory::findOrFail($categoryId);
        if (! $target->is_active) {
            throw \Illuminate\Validation\ValidationException::withMessages(['categoryId' => [__('contact.category_inactive')]]);
        }

        return $target;
    }
}
