<?php

namespace App\Policies;

use App\Models\Media;
use App\Models\OrderAttachment;
use App\Models\Payment;
use App\Models\QuoteRequest;
use App\Models\User;
use App\Services\Chat\ChatService;
use App\Services\Requests\RequestStatusAttachments;
use Illuminate\Auth\Access\HandlesAuthorization;

// Akses berkas privat: admin aktif, atau customer pemilik order untuk bukti bayar dan lampiran order miliknya
// (payments.proof_media_id / order_attachments.media_id → orders.user_id; KEPUTUSAN pembayaran, diperluas BE-3, A-74).
class MediaPolicy
{
    use HandlesAuthorization;

    public function view(User $user, Media $media): bool
    {
        if ($media->isPublic()) {
            return true;
        }

        // Lampiran live chat (ASUMSI A-104): admin bermodul chat atau customer pemilik percakapan; lampiran pesan yang
        // ditarik hanya untuk pihak pengirim. Tamu memakai rute bertoken GET /chat/guest/files/{media}.
        $chat = app(ChatService::class)->userCanViewAttachment($user, $media);
        if ($chat !== null) {
            return $chat;
        }

        // Lampiran status permintaan RFQ/sampel (ASUMSI A-112): admin bermodul orders atau customer pemilik permintaan.
        // Tamu memakai rute bertoken GET /requests/track/{token}/files/{media}.
        $requestFile = app(RequestStatusAttachments::class)->userCanView($user, $media);
        if ($requestFile !== null) {
            return $requestFile;
        }

        if ($user->isAdmin()) {
            return $user->isActive();
        }

        if ($user->isCustomer()) {
            $owns = fn ($q) => $q->where('user_id', $user->id);

            return Payment::where('proof_media_id', $media->id)->whereHas('order', $owns)->exists()
                || OrderAttachment::where('media_id', $media->id)->whereHas('order', $owns)->exists()
                // Lampiran RFQ milik customer (ASUMSI A-100); tamu membuka lewat /requests/track/{token}/attachment.
                || QuoteRequest::where('attachment_media_id', $media->id)->where('user_id', $user->id)->exists();
        }

        return false;
    }
}
