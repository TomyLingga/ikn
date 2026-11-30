<?php

namespace App\Services\Requests;

use App\Models\Media;
use App\Models\QuoteRequest;
use App\Models\RequestStatusHistory;
use App\Models\SampleRequest;
use App\Models\User;
use App\Services\Auth\ModuleAccess;
use App\Services\Media\MediaService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Lampiran pada perubahan status permintaan RFQ/sampel (ASUMSI A-112), mis. Delivery Order, packing list, AWB.
 * Satu pintu unggah, tautkan ke riwayat, bersihkan berkas yatim, dan aturan akses:
 * admin bermodul orders, customer pemilik permintaan (user_id), tamu lewat token pelacakan permintaan itu.
 */
class RequestStatusAttachments
{
    public const TABLE = 'request_status_history_attachments';

    public const COLLECTION = 'request-status-attachments';

    public function __construct(private MediaService $media, private ModuleAccess $modules)
    {
    }

    public static function maxFiles(): int
    {
        return (int) config('requests.status_attachment_max_files', 3);
    }

    public static function maxKb(): int
    {
        return (int) config('ikn.commerce.attachment_max_kb', 10240);
    }

    /** @return array<int, string> */
    public static function mimes(): array
    {
        return (array) config('ikn.commerce.attachment_mimes', ['application/pdf', 'image/jpeg', 'image/png', 'image/webp']);
    }

    /**
     * Unggah berkas ke disk private. Gagal di tengah = berkas yang sudah terunggah dihapus lagi.
     *
     * @param  array<int, UploadedFile>  $files
     * @return array<int, Media>
     */
    public function upload(array $files, User $admin): array
    {
        $stored = [];
        try {
            foreach (array_values($files) as $file) {
                $stored[] = $this->media->upload($file, self::COLLECTION, Media::DISK_PRIVATE, $admin, self::mimes(), self::maxKb());
            }
        } catch (\Throwable $e) {
            $this->discard($stored);
            throw $e;
        }

        return $stored;
    }

    /** Dipanggil di dalam transaksi RequestWorkflow (closure $within). @param  array<int, Media>  $media */
    public function attach(RequestStatusHistory $history, array $media): void
    {
        foreach (array_values($media) as $index => $item) {
            DB::table(self::TABLE)->insert([
                'request_status_history_id' => $history->id,
                'media_id' => $item->id,
                'sort_order' => $index,
                'created_at' => now(),
            ]);
        }
    }

    /** Hapus berkas yang belum dirujuk riwayat mana pun (transisi gagal setelah unggah). @param  array<int, Media>  $media */
    public function discard(array $media): void
    {
        foreach ($media as $item) {
            // Runs inside the caller's catch: a storage error here must not replace the original 409/422 with a 500.
            try {
                if (! DB::table(self::TABLE)->where('media_id', $item->id)->exists()) {
                    $this->media->delete($item);
                }
            } catch (\Throwable $e) {
                Log::warning('request status attachment cleanup failed: '.$e->getMessage(), ['media' => $item->id]);
            }
        }
    }

    /**
     * Hak membuka berkas lewat GET /files/{media}. null = media ini bukan lampiran status permintaan (aturan lain berlaku).
     * Customer lain selalu false (404 di FileController), juga admin tanpa modul orders.
     */
    public function userCanView(User $user, Media $media): ?bool
    {
        $histories = RequestStatusHistory::query()
            ->whereIn('id', DB::table(self::TABLE)->where('media_id', $media->id)->select('request_status_history_id'))
            ->get(['id', 'requestable_type', 'requestable_id']);
        if ($histories->isEmpty()) {
            return null;
        }

        if ($user->isAdmin()) {
            return $user->isActive() && $this->modules->allows($user, RequestNotifier::MODULE);
        }

        if (! $user->isCustomer()) {
            return false;
        }

        foreach ($histories as $history) {
            $class = $history->requestable_type === SampleRequest::MORPH ? SampleRequest::class : ($history->requestable_type === QuoteRequest::MORPH ? QuoteRequest::class : null);
            if ($class && $class::whereKey($history->requestable_id)->where('user_id', $user->id)->exists()) {
                return true;
            }
        }

        return false;
    }

    /**
     * Lampiran status milik permintaan ini (untuk tamu pemegang token); null bila media bukan milik permintaan itu.
     *
     * @param  QuoteRequest|SampleRequest  $request
     */
    public function forRequest($request, int $mediaId): ?Media
    {
        $linked = DB::table(self::TABLE.' as a')
            ->join('request_status_histories as h', 'h.id', '=', 'a.request_status_history_id')
            ->where('a.media_id', $mediaId)
            ->where('h.requestable_type', $request->getMorphClass())
            ->where('h.requestable_id', $request->getKey())
            ->exists();

        return $linked ? Media::find($mediaId) : null;
    }
}
