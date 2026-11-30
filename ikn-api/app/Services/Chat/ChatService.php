<?php

namespace App\Services\Chat;

use App\Exceptions\ApiException;
use App\Models\ChatConversation;
use App\Models\ChatMessage;
use App\Models\Media;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Services\Auth\ModuleAccess;
use App\Services\Cms\SettingsService;
use App\Services\Media\MediaService;
use Illuminate\Http\UploadedFile;
use Illuminate\Database\QueryException;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Satu pintu live chat customer ↔ admin (ASUMSI A-73). Satu percakapan per customer; penghitung belum-dibaca
 * dan pratinjau pesan terakhir disimpan di percakapan agar badge dan daftar kotak masuk murah.
 * Pembaruan di FE lewat polling `?after={id pesan terakhir}`; tidak ada websocket.
 * Pengunjung yang belum login (tamu) mengisi nama/email/telepon dulu; percakapannya dikenali lewat guest_token
 * acak yang disimpan browser, dan bisa diambil alih akunnya setelah login (claim).
 *
 * ASUMSI A-99: pengirim boleh mengedit atau menarik pesannya sendiri selama `ikn.chat.edit_window_seconds`.
 * Tidak ada pesan atau percakapan yang dihapus: pesan yang ditarik tetap tersimpan (retracted_at) dan API tidak
 * lagi mengirim isinya; percakapan hanya bisa diarsipkan admin. Setiap kirim/edit/tarik menaikkan `revision`
 * percakapan dan mencatatnya pada pesan yang berubah, sehingga polling `?after=&rev=` juga membawa pesan lama
 * yang diedit atau ditarik (`changed`).
 *
 * ASUMSI A-104: satu lampiran per pesan (gambar jpg/png/webp atau PDF), disk private lewat MediaService, batas ukuran
 * dari setting `chat.attachment_max_kb`. Akses berkas: admin bermodul chat, customer pemilik percakapan, dan tamu
 * pemegang token (rute GET /chat/guest/files/{media}). Pesan yang ditarik menyembunyikan lampirannya dari lawan bicara;
 * berkasnya tetap disimpan.
 */
class ChatService
{
    public const ATTACHMENT_COLLECTION = 'chat-attachments';

    public function __construct(
        private MediaService $media,
        private SettingsService $settings,
        private ModuleAccess $modules,
    ) {
    }

    /** Pesan per halaman: muatan awal dan tiap halaman `before`. */
    public const PAGE_SIZE = 30;

    /** Batas pesan per polling (`after`) dan per daftar perubahan (`changed`). */
    public const SYNC_LIMIT = 200;

    public const GUEST_TOKEN_LENGTH = 48;

    /** Lama (detik) pesan masih boleh diedit/ditarik pengirimnya; 0 = fitur dimatikan. */
    public static function editWindowSeconds(): int
    {
        return max(0, (int) config('ikn.chat.edit_window_seconds', 60));
    }

    /**
     * Pagar lampiran tamu, dipanggil sebelum berkas disimpan: pesan berberkas maksimal
     * `ikn.chat.guest_attachments_per_minute` per menit per IP dan per percakapan (429 CHAT_ATTACHMENT_RATE_LIMITED),
     * lalu kuota 24 jam per percakapan `guest_daily_attachment_count` berkas / `guest_daily_attachment_kb` KB termasuk
     * berkas ini (429 CHAT_ATTACHMENT_QUOTA), dan `guest_daily_attachments_per_ip` berkas per 24 jam untuk semua percakapan
     * tamu dari satu IP. Lampiran yang ditarik tetap dihitung karena berkasnya tetap tersimpan.
     *
     * @throws ApiException 429
     */
    public function assertGuestAttachmentAllowed(ChatConversation $conversation, UploadedFile $file, ?string $ip): void
    {
        $perMinute = max(1, (int) config('ikn.chat.guest_attachments_per_minute', 5));
        $keys = ['chat-guest-file:conv:'.$conversation->id, 'chat-guest-file:ip:'.sha1((string) $ip)];
        foreach ($keys as $key) {
            if (RateLimiter::tooManyAttempts($key, $perMinute)) {
                $seconds = max(1, RateLimiter::availableIn($key));
                throw new ApiException(429, 'CHAT_ATTACHMENT_RATE_LIMITED', __('notifications.chat_attachment_rate_limited', ['seconds' => $seconds]), ['retryAfter' => $seconds]);
            }
        }
        $ipDay = 'chat-guest-file:ip-day:'.sha1((string) $ip);
        $perIpDay = max(1, (int) config('ikn.chat.guest_daily_attachments_per_ip', 40));
        if (RateLimiter::tooManyAttempts($ipDay, $perIpDay)) {
            throw new ApiException(429, 'CHAT_ATTACHMENT_QUOTA', __('notifications.chat_attachment_quota', [
                'count' => $perIpDay,
                'mb' => round(max(1, (int) config('ikn.chat.guest_daily_attachment_kb', 51200)) / 1024),
            ]), ['maxFiles' => $perIpDay, 'scope' => 'ip']);
        }
        foreach ($keys as $key) {
            RateLimiter::hit($key, 60);
        }

        $maxCount = max(1, (int) config('ikn.chat.guest_daily_attachment_count', 20));
        $maxKb = max(1, (int) config('ikn.chat.guest_daily_attachment_kb', 51200));
        $used = DB::table('chat_messages')
            ->join('media', 'media.id', '=', 'chat_messages.attachment_media_id')
            ->where('chat_messages.conversation_id', $conversation->id)
            ->where('chat_messages.sender_role', ChatMessage::ROLE_CUSTOMER)
            ->where('chat_messages.created_at', '>=', now()->subDay())
            ->selectRaw('count(*) as files, coalesce(sum(media.size), 0) as bytes')
            ->first();
        $files = (int) ($used->files ?? 0);
        $bytes = (int) ($used->bytes ?? 0) + (int) $file->getSize();
        if ($files + 1 > $maxCount || $bytes > $maxKb * 1024) {
            throw new ApiException(429, 'CHAT_ATTACHMENT_QUOTA', __('notifications.chat_attachment_quota', [
                'count' => $maxCount,
                'mb' => round($maxKb / 1024),
            ]), ['maxFiles' => $maxCount, 'maxKb' => $maxKb, 'usedFiles' => $files, 'scope' => 'conversation']);
        }
        RateLimiter::hit($ipDay, 86400);
    }

    /** Batas ukuran lampiran chat (KB) dari setting `chat.attachment_max_kb`. */
    public function attachmentMaxKb(): int
    {
        return max(1, (int) ($this->settings->get('chat.attachment_max_kb') ?: config('ikn.chat.attachment_max_kb', 5120)));
    }

    /**
     * Simpan lampiran pesan ke disk private. Jenis di luar config ikn.chat.attachment_mimes → 415, melebihi setting → 413.
     *
     * @throws ApiException 413 FILE_TOO_LARGE | 415 UNSUPPORTED_MEDIA_TYPE
     */
    public function storeAttachment(UploadedFile $file, ?User $uploader): Media
    {
        return $this->media->upload(
            $file,
            self::ATTACHMENT_COLLECTION,
            Media::DISK_PRIVATE,
            $uploader,
            config('ikn.chat.attachment_mimes', ['image/jpeg', 'image/png', 'image/webp', 'application/pdf']),
            $this->attachmentMaxKb()
        );
    }

    /**
     * Boleh user yang login membuka lampiran chat ini? null = media bukan lampiran chat (aturan lain yang berlaku).
     * Admin perlu modul chat; customer hanya lampiran di percakapannya. Lampiran pesan yang ditarik hanya untuk pihak
     * pengirim.
     */
    public function userCanViewAttachment(User $user, Media $media): ?bool
    {
        $message = ChatMessage::with('conversation')->where('attachment_media_id', $media->id)->first();
        if (! $message) {
            return null;
        }

        if ($user->isAdmin()) {
            $allowed = $this->modules->allows($user, 'chat');
            $side = ChatMessage::ROLE_ADMIN;
        } else {
            $allowed = $user->isCustomer() && $message->conversation && (int) $message->conversation->user_id === (int) $user->id;
            $side = ChatMessage::ROLE_CUSTOMER;
        }

        return $allowed && $this->attachmentVisibleTo($message, $side);
    }

    /** Lampiran pesan di percakapan tamu ini yang boleh dibuka tamu pemegang token; null bila tidak ada/tidak boleh. */
    public function guestAttachment(ChatConversation $conversation, int $mediaId): ?Media
    {
        $message = ChatMessage::with('attachment')->where('conversation_id', $conversation->id)->where('attachment_media_id', $mediaId)->first();

        return $message && $this->attachmentVisibleTo($message, ChatMessage::ROLE_CUSTOMER) ? $message->attachment : null;
    }

    /** Pesan ditarik: lampiran hanya terlihat oleh pihak pengirim (berkas tidak dihapus). */
    private function attachmentVisibleTo(ChatMessage $message, string $side): bool
    {
        return ! $message->isRetracted() || $message->sender_role === $side;
    }

    public function find(User $customer): ?ChatConversation
    {
        return ChatConversation::where('user_id', $customer->id)->first();
    }

    public function conversationFor(User $customer): ChatConversation
    {
        try {
            return ChatConversation::firstOrCreate(['user_id' => $customer->id]);
        } catch (QueryException $e) {
            // Dua request pertama bersamaan: unique(user_id) menolak salah satunya, ambil yang sudah ada.
            return ChatConversation::where('user_id', $customer->id)->firstOrFail();
        }
    }

    public function findGuest(string $token): ?ChatConversation
    {
        return $token === '' ? null : ChatConversation::whereNull('user_id')->where('guest_token', $token)->first();
    }

    /** Percakapan baru untuk tamu; token dikembalikan sekali kepada browser tamu (kolom hidden di JSON). */
    public function startGuest(array $guest): ChatConversation
    {
        return ChatConversation::create([
            'user_id' => null,
            'guest_token' => Str::random(self::GUEST_TOKEN_LENGTH),
            'guest_name' => trim((string) Arr::get($guest, 'name')),
            'guest_email' => strtolower(trim((string) Arr::get($guest, 'email'))),
            'guest_phone' => trim((string) Arr::get($guest, 'phone')) ?: null,
        ]);
    }

    /**
     * Tamu yang kemudian login: percakapan tamunya menjadi milik akun bila akun itu belum punya percakapan;
     * bila sudah punya, pesan tamu dipindahkan ke percakapan akun. Mengembalikan percakapan akun.
     * Baris percakapan tamu yang sudah kosong dilepas setelah pesannya dipindahkan; tidak ada pesan yang hilang.
     */
    public function claim(ChatConversation $guest, User $customer): ChatConversation
    {
        return DB::transaction(function () use ($guest, $customer) {
            $existing = ChatConversation::where('user_id', $customer->id)->lockForUpdate()->first();
            if (! $existing) {
                $guest->forceFill(['user_id' => $customer->id, 'guest_token' => null])->save();

                return $guest->fresh();
            }

            // Pesan pindahan diberi revisi baru agar admin yang sedang membuka percakapan akun menerimanya lewat `changed`.
            $revision = max((int) $existing->revision, (int) $guest->revision) + 1;
            $guestIsNewer = $guest->last_message_at && (! $existing->last_message_at || $guest->last_message_at->gt($existing->last_message_at));

            ChatMessage::where('conversation_id', $guest->id)->update(['conversation_id' => $existing->id, 'revision' => $revision]);
            $update = [
                'customer_unread' => DB::raw('customer_unread + '.(int) $guest->customer_unread),
                'admin_unread' => DB::raw('admin_unread + '.(int) $guest->admin_unread),
                'revision' => $revision,
                'last_message_preview' => $guestIsNewer ? $guest->last_message_preview : $existing->last_message_preview,
                'last_sender_role' => $guestIsNewer ? $guest->last_sender_role : $existing->last_sender_role,
                'last_message_at' => $guestIsNewer ? $guest->last_message_at : $existing->last_message_at,
            ];
            if (! $guest->isArchived()) {
                // Pesan tamu yang masih aktif tidak boleh tersembunyi di arsip percakapan akun.
                $update['archived_at'] = null;
                $update['archived_by'] = null;
            }
            ChatConversation::whereKey($existing->id)->update($update);
            $guest->delete();

            return $existing->fresh();
        });
    }

    /**
     * @param  array|null  $context  hasil resolveContext(); $sender null = tamu
     * @param  Media|null  $attachment  hasil storeAttachment() (ASUMSI A-104); isi boleh kosong bila ada lampiran
     */
    public function send(ChatConversation $conversation, ?User $sender, string $role, string $body, ?array $context = null, ?Media $attachment = null): ChatMessage
    {
        $body = trim($body);
        if ($body === '' && ! $attachment) {
            throw ValidationException::withMessages(['body' => [__('validation.required', ['attribute' => 'body'])]]);
        }

        return DB::transaction(function () use ($conversation, $sender, $role, $body, $context, $attachment) {
            $revision = (int) $this->lockConversation($conversation->id)->revision + 1;

            $message = ChatMessage::create([
                'conversation_id' => $conversation->id,
                'sender_id' => $sender?->id,
                'sender_role' => $role,
                'body' => $body,
                'context' => $context,
                'attachment_media_id' => $attachment?->id,
                'revision' => $revision,
            ]);
            if ($attachment) {
                $message->setRelation('attachment', $attachment);
            }

            // Pengirim dianggap sudah membaca pesan lawan; penghitung lawan naik satu (atomik di DB).
            $theirs = $role === ChatMessage::ROLE_CUSTOMER ? 'admin_unread' : 'customer_unread';
            $mine = $role === ChatMessage::ROLE_CUSTOMER ? 'customer_unread' : 'admin_unread';
            $update = [
                $theirs => DB::raw($theirs.' + 1'),
                $mine => 0,
                'revision' => $revision,
                'last_message_preview' => $this->preview($body !== '' ? $body : $this->attachmentPreview($attachment)),
                'last_sender_role' => $role,
                'last_message_at' => now(),
            ];
            if ($role === ChatMessage::ROLE_CUSTOMER) {
                // Pesan baru dari customer/tamu mengeluarkan percakapan dari arsip; balasan admin tidak.
                $update['archived_at'] = null;
                $update['archived_by'] = null;
            }
            ChatConversation::whereKey($conversation->id)->update($update);

            $message->setRelation('sender', $sender);

            return $message->setRelation('conversation', $conversation);
        });
    }

    /**
     * Pesan di percakapan ini yang boleh diubah pemanggil: customer/tamu = pesan sisi customer di percakapannya,
     * admin = hanya pesan yang ia kirim sendiri.
     *
     * @throws ApiException 404 bila pesan bukan bagian percakapan ini, 403 bila pesan milik pihak lain
     */
    public function ownMessage(ChatConversation $conversation, int $messageId, string $role, ?User $admin = null): ChatMessage
    {
        $message = ChatMessage::with(['sender', 'attachment'])->where('conversation_id', $conversation->id)->whereKey($messageId)->first();
        if (! $message) {
            throw ApiException::notFound();
        }
        if (! $this->isOwn($message, $role === ChatMessage::ROLE_ADMIN, $admin)) {
            throw ApiException::forbidden(__('notifications.chat_message_not_yours'));
        }

        return $message;
    }

    /**
     * Ubah isi pesan selama jendela edit masih terbuka. Isi sebelumnya disimpan di edit_history.
     *
     * @throws ApiException 409 CHAT_EDIT_WINDOW_PASSED | CHAT_MESSAGE_RETRACTED
     */
    public function edit(ChatMessage $message, string $body): ChatMessage
    {
        $body = trim($body);

        return DB::transaction(function () use ($message, $body) {
            $revision = (int) $this->lockConversation($message->conversation_id)->revision + 1;
            $message->refresh();
            $this->assertChangeable($message);

            if ($message->body === $body) {
                return $message; // tidak ada yang berubah: tanpa tanda "diedit", tanpa revisi baru
            }

            $history = $message->edit_history ?? [];
            $history[] = ['body' => $message->body, 'at' => now()->toIso8601String()];
            $message->forceFill(['body' => $body, 'edited_at' => now(), 'edit_history' => $history, 'revision' => $revision])->save();

            $update = ['revision' => $revision];
            if ($this->isLatest($message)) {
                $update['last_message_preview'] = $this->preview($body);
            }
            ChatConversation::whereKey($message->conversation_id)->update($update);

            return $message;
        });
    }

    /**
     * Tarik pesan selama jendela edit masih terbuka. Barisnya tetap ada (retracted_at); API tidak lagi mengirim
     * isinya. Bila pesan itu belum dibaca lawan, penghitung belum-dibaca lawan turun satu; bila itu pesan terakhir,
     * pratinjau percakapan dikosongkan (daftar admin menampilkan "Pesan ditarik").
     *
     * @throws ApiException 409 CHAT_EDIT_WINDOW_PASSED | CHAT_MESSAGE_RETRACTED
     */
    public function retract(ChatMessage $message): ChatMessage
    {
        return DB::transaction(function () use ($message) {
            $conversation = $this->lockConversation($message->conversation_id);
            $revision = (int) $conversation->revision + 1;
            $message->refresh();
            $this->assertChangeable($message);

            $update = ['revision' => $revision];

            // Pesan belum dibaca lawan = termasuk N pesan terakhir (yang belum ditarik) dari pihak pengirim,
            // N = penghitung belum-dibaca lawan.
            $counter = $message->sender_role === ChatMessage::ROLE_CUSTOMER ? 'admin_unread' : 'customer_unread';
            $unread = (int) $conversation->{$counter};
            if ($unread > 0) {
                $newer = ChatMessage::where('conversation_id', $message->conversation_id)
                    ->where('sender_role', $message->sender_role)
                    ->whereNull('retracted_at')
                    ->where('id', '>', $message->id)
                    ->count();
                if ($newer < $unread) {
                    $update[$counter] = DB::raw('GREATEST('.$counter.' - 1, 0)');
                }
            }
            if ($this->isLatest($message)) {
                $update['last_message_preview'] = null;
            }

            $message->forceFill(['retracted_at' => now(), 'revision' => $revision])->save();
            ChatConversation::whereKey($message->conversation_id)->update($update);

            return $message;
        });
    }

    /** Arsipkan percakapan (admin). Bukan perubahan isi: revisi tidak naik. Mengarsipkan ulang tidak mengubah apa-apa. */
    public function archive(ChatConversation $conversation, User $admin): ChatConversation
    {
        if (! $conversation->isArchived()) {
            $conversation->forceFill(['archived_at' => now(), 'archived_by' => $admin->id])->save();
        }

        return $conversation;
    }

    public function unarchive(ChatConversation $conversation): ChatConversation
    {
        if ($conversation->isArchived()) {
            $conversation->forceFill(['archived_at' => null, 'archived_by' => null])->save();
        }

        return $conversation;
    }

    /** Tandai semua pesan lawan sudah dibaca oleh pihak $readerRole. */
    public function markRead(ChatConversation $conversation, string $readerRole): void
    {
        $column = $readerRole === ChatMessage::ROLE_CUSTOMER ? 'customer_unread' : 'admin_unread';
        if ((int) $conversation->{$column} === 0) {
            return;
        }
        // Tanpa menyentuh updated_at: membaca bukan perubahan isi percakapan.
        DB::table('chat_conversations')->where('id', $conversation->id)->update([$column => 0]);
        $conversation->{$column} = 0;
        $conversation->syncOriginalAttribute($column);
    }

    /**
     * Pesan urut naik. `after` = pesan lebih baru dari id itu (polling); `before` = halaman lebih lama;
     * tanpa keduanya = PAGE_SIZE pesan terakhir.
     *
     * @return array{0: Collection<int, ChatMessage>, 1: bool} [pesan, masih ada yang lebih lama]
     */
    public function messages(ChatConversation $conversation, ?int $after = null, ?int $before = null): array
    {
        $query = ChatMessage::with(['sender', 'attachment'])->where('conversation_id', $conversation->id);

        if ($after !== null) {
            return [$query->where('id', '>', $after)->orderBy('id')->limit(self::SYNC_LIMIT)->get(), false];
        }

        $rows = $query->when($before !== null, fn ($q) => $q->where('id', '<', $before))
            ->orderByDesc('id')->limit(self::PAGE_SIZE + 1)->get();
        $hasMore = $rows->count() > self::PAGE_SIZE;

        return [$rows->take(self::PAGE_SIZE)->reverse()->values(), $hasMore];
    }

    /**
     * Pesan yang berubah (diedit, ditarik, atau dipindahkan dari percakapan tamu) setelah revisi `$revision`.
     * `$upToId` membatasi pada pesan yang sudah dimiliki klien; pesan lebih baru datang lewat `after`.
     *
     * @return Collection<int, ChatMessage>
     */
    public function changedSince(ChatConversation $conversation, int $revision, ?int $upToId = null): Collection
    {
        if ($revision >= (int) $conversation->revision) {
            return collect();
        }

        return ChatMessage::with(['sender', 'attachment'])
            ->where('conversation_id', $conversation->id)
            ->where('revision', '>', $revision)
            ->when($upToId !== null, fn ($q) => $q->where('id', '<=', $upToId))
            ->orderBy('id')->limit(self::SYNC_LIMIT)->get();
    }

    /**
     * Isi respons GET utas yang sama untuk customer, tamu, dan admin: halaman pesan, tanda masih ada yang lebih
     * lama, pesan yang berubah sejak revisi klien (`rev`), dan lama jendela edit.
     *
     * `$conversation` wajib dimuat SEBELUM pemanggilan ini dan revisinya yang dikirim ke klien: perubahan yang
     * masuk setelah percakapan dibaca punya revisi lebih besar, jadi ikut pada polling berikutnya (tidak terlewat).
     *
     * @param  array  $query  nilai tervalidasi `after`, `before`, `rev` (boleh tidak ada)
     * @param  User|null  $viewer  admin yang melihat (untuk menandai pesan miliknya); null di sisi customer/tamu
     * @param  string|null  $guestToken  diisi untuk tamu: URL lampiran memakai rute bertoken
     */
    public function threadPayload(ChatConversation $conversation, array $query, bool $forAdmin, ?User $viewer = null, ?string $guestToken = null): array
    {
        $int = fn (string $key) => isset($query[$key]) && $query[$key] !== '' ? (int) $query[$key] : null;
        $after = $int('after');
        $rev = $int('rev');

        [$messages, $hasMore] = $this->messages($conversation, $after, $int('before'));
        $changed = $rev === null ? collect() : $this->changedSince($conversation, $rev, $after);
        $present = fn (ChatMessage $m) => $this->presentMessage($m, $forAdmin, $conversation->guest_name, $viewer, $guestToken);

        return [
            'messages' => $messages->map($present)->values()->all(),
            'hasMore' => $hasMore,
            'changed' => $changed->map($present)->values()->all(),
            'editWindowSeconds' => self::editWindowSeconds(),
            'attachmentMaxKb' => $this->attachmentMaxKb(),
        ];
    }

    /** Respons GET utas untuk customer yang belum punya percakapan. */
    public function emptyThread(): array
    {
        return ['conversation' => null, 'messages' => [], 'hasMore' => false, 'changed' => [], 'editWindowSeconds' => self::editWindowSeconds(), 'attachmentMaxKb' => $this->attachmentMaxKb()];
    }

    /**
     * Rujukan produk/order yang dilampirkan customer pada pesan: disimpan sebagai snapshot ringkas.
     *
     * @throws ValidationException rujukan tidak ditemukan / bukan milik customer
     */
    public function resolveContext(User $customer, ?array $context): ?array
    {
        if (! $context || empty($context['type'])) {
            return null;
        }

        if ($context['type'] === ChatMessage::CONTEXT_PRODUCT) {
            $product = Product::published()->with('images.media')->where('slug', (string) ($context['slug'] ?? ''))->first();
            if (! $product) {
                throw ValidationException::withMessages(['context' => [__('notifications.chat_context_invalid')]]);
            }

            return [
                'type' => ChatMessage::CONTEXT_PRODUCT,
                'slug' => $product->slug,
                'code' => $product->code,
                'name' => $product->name,
                'image' => $product->primaryImageUrl(),
                // Harga dalam mata uang pasar customer (ASUMSI A-86): ekspor melihat USD (sen), lokal rupiah.
                'price' => $product->effectivePriceMinor($customer->currency()),
                'currency' => $customer->currency(),
                'unit' => $product->unit,
            ];
        }

        $order = Order::ownedBy($customer)->where('number', (string) ($context['number'] ?? ''))->first();
        if (! $order) {
            throw ValidationException::withMessages(['context' => [__('notifications.chat_context_invalid')]]);
        }

        return [
            'type' => ChatMessage::CONTEXT_ORDER,
            'number' => $order->number,
            'status' => $order->status,
            'grandTotal' => $order->grandTotalInt(),
            'currency' => $order->currencyCode(),
            // Keluarga serah terima (pickup|door|port) agar label status mengikuti varian Loco/pelabuhan.
            'family' => $order->shipping_snapshot['family'] ?? ($order->isPickup() ? 'pickup' : ($order->isPort() ? 'port' : null)),
        ];
    }

    /**
     * Bentuk pesan di JSON. Nama admin hanya ditampilkan ke admin; customer melihat penjual sebagai satu pihak.
     * Pesan tamu (sender null) memakai nama dari formulir tamu. Pesan yang ditarik dikirim tanpa isi dan rujukan.
     * `editableSeconds` = sisa detik pemirsa masih boleh mengedit/menarik pesan ini (0 = bukan pesannya, sudah
     * ditarik, atau lewat batas); FE menghitung tenggat dari saat respons diterima, jadi tidak bergantung jam browser.
     *
     * @param  User|null  $viewer  admin yang melihat; diabaikan di sisi customer/tamu
     * @param  string|null  $guestToken  tamu: URL lampiran lewat GET /chat/guest/files/{media}?token=
     */
    public function presentMessage(ChatMessage $message, bool $forAdmin, ?string $guestName = null, ?User $viewer = null, ?string $guestToken = null): array
    {
        $showName = $forAdmin || $message->sender_role === ChatMessage::ROLE_CUSTOMER;
        $name = null;
        if ($showName) {
            $name = $message->relationLoaded('sender') && $message->sender ? $message->sender->name : null;
            if ($name === null && $message->sender_role === ChatMessage::ROLE_CUSTOMER) {
                $name = $guestName;
            }
        }
        $retracted = $message->isRetracted();

        return [
            'id' => $message->id,
            'role' => $message->sender_role,
            'body' => $retracted ? '' : $message->body,
            'context' => $retracted ? null : $message->context,
            // Lampiran (ASUMSI A-104); pesan ditarik = tanpa lampiran di API untuk kedua pihak, berkasnya tetap disimpan.
            'attachment' => $retracted ? null : $this->presentAttachment($message, $guestToken),
            'senderName' => $name,
            'createdAt' => optional($message->created_at)->toApiString(),
            'editedAt' => $retracted ? null : optional($message->edited_at)->toApiString(),
            'retracted' => $retracted,
            'retractedAt' => optional($message->retracted_at)->toApiString(),
            'editableSeconds' => $this->editableSeconds($message, $forAdmin, $viewer),
        ];
    }

    /** { mediaId, url, originalName, mime, size, kind image|pdf, width?, height? } atau null. */
    private function presentAttachment(ChatMessage $message, ?string $guestToken): ?array
    {
        if (! $message->attachment_media_id) {
            return null;
        }
        $media = $message->relationLoaded('attachment') ? $message->attachment : $message->attachment()->first();
        if (! $media) {
            return null;
        }

        $url = $guestToken !== null
            ? url('/api/v1/chat/guest/files/'.$media->id).'?token='.rawurlencode($guestToken)
            : $media->url();

        return [
            'mediaId' => $media->id,
            'url' => $url,
            'originalName' => $media->original_name,
            'mime' => $media->mime,
            'size' => (int) $media->size,
            'kind' => str_starts_with((string) $media->mime, 'image/') ? 'image' : 'pdf',
            'width' => $media->meta['width'] ?? null,
            'height' => $media->meta['height'] ?? null,
        ];
    }

    private function attachmentPreview(?Media $attachment): string
    {
        // Pratinjau dibaca kedua pihak (kotak masuk admin berbahasa Indonesia): selalu 'id', bukan bahasa request pengirim.
        return $attachment ? __('notifications.chat_attachment_preview', ['name' => $attachment->original_name], 'id') : '';
    }

    /** Bentuk percakapan untuk customer. */
    public function presentForCustomer(?ChatConversation $conversation): ?array
    {
        if (! $conversation) {
            return null;
        }

        return [
            'id' => $conversation->id,
            'unread' => (int) $conversation->customer_unread,
            'lastMessageAt' => optional($conversation->last_message_at)->toApiString(),
            'revision' => (int) $conversation->revision,
        ];
    }

    /** Bentuk percakapan untuk kotak masuk admin (butuh with('customer.profile', 'archiver')); tamu → `guest` terisi, `customer` null. */
    public function presentForAdmin(ChatConversation $conversation): array
    {
        $customer = $conversation->customer;
        $archiver = $conversation->archived_by ? $conversation->archiver : null;

        return [
            'id' => $conversation->id,
            'kind' => $conversation->isGuest() ? 'guest' : 'customer',
            'customer' => $customer ? [
                'id' => $customer->id,
                'name' => $customer->name,
                'company' => $customer->profile?->company,
                'email' => $customer->email,
                'status' => $customer->status,
            ] : null,
            'guest' => $conversation->isGuest() ? [
                'name' => $conversation->guest_name,
                'email' => $conversation->guest_email,
                'phone' => $conversation->guest_phone,
            ] : null,
            'unread' => (int) $conversation->admin_unread,
            'lastMessagePreview' => $conversation->last_message_preview,
            // Pesan terakhir ditarik pengirimnya: pratinjau kosong, FE menampilkan "Pesan ditarik".
            'lastMessageRetracted' => $conversation->last_message_at !== null && $conversation->last_message_preview === null,
            'lastSenderRole' => $conversation->last_sender_role,
            'lastMessageAt' => optional($conversation->last_message_at)->toApiString(),
            'createdAt' => optional($conversation->created_at)->toApiString(),
            'revision' => (int) $conversation->revision,
            'archived' => $conversation->isArchived(),
            'archivedAt' => optional($conversation->archived_at)->toApiString(),
            'archivedBy' => $archiver ? ['id' => $archiver->id, 'name' => $archiver->name] : null,
        ];
    }

    /** Jumlah percakapan aktif (tidak diarsipkan) yang punya pesan customer belum dibaca (badge sidebar admin). */
    public function adminUnreadConversations(): int
    {
        return ChatConversation::whereNull('archived_at')->where('admin_unread', '>', 0)->count();
    }

    /** Jumlah percakapan di arsip (angka tab Arsip). */
    public function archivedConversations(): int
    {
        return ChatConversation::whereNotNull('archived_at')->whereNotNull('last_message_at')->count();
    }

    /** Kunci baris percakapan sampai transaksi selesai: kirim/edit/tarik pada satu percakapan berjalan berurutan. */
    private function lockConversation(int $id): object
    {
        $row = DB::table('chat_conversations')->where('id', $id)->lockForUpdate()->first();
        if (! $row) {
            throw ApiException::notFound();
        }

        return $row;
    }

    /** @throws ApiException pesan sudah ditarik atau jendela edit sudah lewat */
    private function assertChangeable(ChatMessage $message): void
    {
        if ($message->isRetracted()) {
            throw ApiException::conflict('CHAT_MESSAGE_RETRACTED', __('notifications.chat_message_retracted'));
        }

        $window = self::editWindowSeconds();
        // Jendela 0 = fitur dimatikan: tolak juga pesan yang dikirim pada detik yang sama.
        if ($window === 0 || ! $message->created_at || $message->created_at->copy()->addSeconds($window)->lt(now())) {
            throw ApiException::conflict('CHAT_EDIT_WINDOW_PASSED', __('notifications.chat_edit_window_passed', ['seconds' => $window]), ['windowSeconds' => $window]);
        }
    }

    /** Pesan milik pemirsa: sisi customer = semua pesan customer di percakapannya; admin = pesan yang ia kirim sendiri. */
    private function isOwn(ChatMessage $message, bool $forAdmin, ?User $viewer): bool
    {
        if (! $forAdmin) {
            return $message->sender_role === ChatMessage::ROLE_CUSTOMER;
        }

        return $message->sender_role === ChatMessage::ROLE_ADMIN && $viewer !== null && (int) $message->sender_id === (int) $viewer->id;
    }

    private function editableSeconds(ChatMessage $message, bool $forAdmin, ?User $viewer): int
    {
        if ($message->isRetracted() || ! $message->created_at || ! $this->isOwn($message, $forAdmin, $viewer)) {
            return 0;
        }

        return max(0, $message->created_at->getTimestamp() + self::editWindowSeconds() - now()->getTimestamp());
    }

    private function isLatest(ChatMessage $message): bool
    {
        return ! ChatMessage::where('conversation_id', $message->conversation_id)->where('id', '>', $message->id)->exists();
    }

    private function preview(string $body): string
    {
        return Str::limit(preg_replace('/\s+/u', ' ', $body), 150);
    }
}
