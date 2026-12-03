<?php

namespace App\Http\Controllers\Api\V1\PublicSite;

use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Requests\PublicSite\StoreContactRequest;
use App\Models\ContactCategory;
use App\Models\ContactMessage;
use App\Services\Requests\RequestNotifier;

// Formulir kontak publik (ASUMSI A-22). Kategori wajib dan harus aktif (ASUMSI A-114); pesan baru memberi tahu admin
// yang boleh membuka kategorinya lewat lonceng, dan penerima email kategori lewat email (A-100, A-115).
class ContactController extends ApiController
{
    public function store(StoreContactRequest $request, RequestNotifier $notifier)
    {
        $data = $request->validated();
        $category = ContactCategory::findOrFail($data['categoryId']);

        $message = ContactMessage::create([
            // type lama dipertahankan untuk laporan: kategori penawaran harga = quote.
            'type' => $category->slug === ContactCategory::SLUG_QUOTE ? ContactMessage::TYPE_QUOTE : ($data['type'] ?? ContactMessage::TYPE_CONTACT),
            'category_id' => $category->id,
            'name' => $data['name'],
            'email' => $data['email'],
            'phone' => $data['phone'] ?? null,
            'subject' => $data['subject'] ?? null,
            'message' => $data['message'],
            'meta' => array_filter([
                'productSlug' => $data['productSlug'] ?? null,
                'ip' => $request->ip(),
                'userAgent' => mb_substr((string) $request->userAgent(), 0, 255),
            ]),
        ]);

        $notifier->contactReceived($message);

        return $this->created(
            ['id' => $message->id, 'category' => $category->toSummary(), 'receivedAt' => $message->created_at->toApiString()],
            ['message' => __('api.contact_received')]
        );
    }
}
