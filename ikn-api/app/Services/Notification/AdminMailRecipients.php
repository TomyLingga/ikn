<?php

namespace App\Services\Notification;

use App\Models\ContactCategory;
use App\Models\User;
use App\Services\Auth\ModuleAccess;
use App\Services\Cms\SettingsService;
use App\Services\Contact\ContactAccess;
use Illuminate\Mail\Mailable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Satu pintu penerima email untuk admin (ASUMSI A-115). Tiap jenis notifikasi punya daftar alamat di pengaturan
 * `notify.<jenis>` (Pengaturan Situs, kartu "Penerima email notifikasi"); pesan kontak memakai daftar email kategorinya.
 * Aturan seragam: daftar terisi = email hanya ke alamat itu; daftar kosong = ke akun admin aktif yang punya modul
 * terkait (pesan kontak: akun yang boleh membuka kategorinya). Lonceng panel admin tidak diatur di sini.
 *
 * Notifier tidak boleh memanggil ModuleAccess::adminsWith() sendiri untuk email admin; pakai forType()/
 * forContactCategory() lalu deliver().
 */
class AdminMailRecipients
{
    public const TYPE_WBS = 'wbs';
    public const TYPE_QUOTE_REQUESTS = 'quote_requests';
    public const TYPE_SAMPLE_REQUESTS = 'sample_requests';
    public const TYPE_ORDERS = 'orders';
    public const TYPE_PAYMENTS = 'payments';
    public const TYPE_CUSTOMERS = 'customers';

    /** Jenis notifikasi → modul admin yang menerima email bila daftar alamatnya kosong. */
    public const MODULE_BY_TYPE = [
        self::TYPE_WBS => 'wbs',
        self::TYPE_QUOTE_REQUESTS => 'orders',
        self::TYPE_SAMPLE_REQUESTS => 'orders',
        self::TYPE_ORDERS => 'orders',
        self::TYPE_PAYMENTS => 'payments',
        self::TYPE_CUSTOMERS => 'customers',
    ];

    public const TYPES = [
        self::TYPE_WBS, self::TYPE_QUOTE_REQUESTS, self::TYPE_SAMPLE_REQUESTS,
        self::TYPE_ORDERS, self::TYPE_PAYMENTS, self::TYPE_CUSTOMERS,
    ];

    public function __construct(private ModuleAccess $access, private SettingsService $settings, private ContactAccess $contacts)
    {
    }

    /** @return AdminMailRecipient[] */
    public function forType(string $type): array
    {
        $module = self::MODULE_BY_TYPE[$type] ?? null;
        if ($module === null) {
            Log::warning('unknown admin mail type: '.$type);

            return [];
        }

        try {
            $emails = $this->cleanList($this->settings->get('notify.'.$type));

            return $emails !== [] ? $this->fromAddresses($emails) : $this->fromUsers($this->access->adminsWith($module));
        } catch (Throwable $e) {
            Log::warning('admin mail recipients unavailable: '.$e->getMessage(), ['type' => $type]);

            return [];
        }
    }

    /** @return AdminMailRecipient[] */
    public function forContactCategory(?ContactCategory $category): array
    {
        try {
            if (! $category) {
                return $this->fromUsers($this->access->adminsWith(ContactAccess::MODULE));
            }
            $emails = $this->cleanList($category->emailList());

            return $emails !== [] ? $this->fromAddresses($emails) : $this->fromUsers($this->contacts->adminsFor($category));
        } catch (Throwable $e) {
            Log::warning('admin mail recipients unavailable: '.$e->getMessage(), ['category' => $category?->id]);

            return [];
        }
    }

    /**
     * Kirim satu email per penerima. $make menerima akun admin (atau null untuk alamat polos) dan mengembalikan
     * Mailable baru. Kegagalan satu penerima dicatat dan tidak menghentikan penerima lain maupun aksi pemanggil.
     *
     * @param  AdminMailRecipient[]  $recipients
     * @param  callable(?User): Mailable  $make
     */
    public function deliver(array $recipients, callable $make, string $context = 'admin'): void
    {
        foreach ($recipients as $recipient) {
            try {
                Mail::to($recipient->address())->send($make($recipient->user));
            } catch (Throwable $e) {
                Log::warning($context.' notification failed: '.$e->getMessage(), ['to' => $recipient->email]);
            }
        }
    }

    /**
     * @param  Collection<int, User>  $users
     * @return AdminMailRecipient[]
     */
    private function fromUsers(Collection $users): array
    {
        $out = [];
        foreach ($users as $user) {
            $email = strtolower(trim((string) $user->email));
            if ($email !== '' && ! isset($out[$email])) {
                $out[$email] = new AdminMailRecipient($email, $user);
            }
        }

        return array_values($out);
    }

    /**
     * Alamat yang sama dengan email akun admin aktif memakai akun itu (sapaan dengan nama, bahasa akun).
     *
     * @param  string[]  $emails
     * @return AdminMailRecipient[]
     */
    private function fromAddresses(array $emails): array
    {
        $users = User::admins()->where('status', User::STATUS_ACTIVE)->whereIn('email', $emails)->get()->keyBy('email');

        return array_map(fn (string $email) => new AdminMailRecipient($email, $users[$email] ?? null), $emails);
    }

    /** @return string[] alamat valid, huruf kecil, tanpa ganda */
    private function cleanList($value): array
    {
        $out = [];
        foreach (is_array($value) ? $value : [] as $email) {
            $email = is_string($email) ? strtolower(trim($email)) : '';
            if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL) !== false) {
                $out[$email] = true;
            }
        }

        return array_keys($out);
    }
}
