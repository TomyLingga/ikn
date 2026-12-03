<?php

namespace App\Services\Account;

use App\Mail\Account\CustomerRegisteredAdmin;
use App\Mail\Account\VerifyEmail;
use App\Models\CustomerProfile;
use App\Models\User;
use App\Services\Notification\AdminMailRecipients;
use App\Services\Notification\InAppNotifier;
use App\Services\Requests\RequestTracker;
use App\Support\Countries;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;

// Registrasi customer: user pending + profil, lalu email verifikasi (URL bertanda tangan 60 menit, ASUMSI A-25).
// Negara dan alamat perusahaan dicatat untuk admin (ASUMSI A-86); pasar selalu local sampai admin mengubahnya.
class RegistrationService
{
    public const VERIFY_TTL_MINUTES = 60;

    public function __construct(private InAppNotifier $inApp, private AdminMailRecipients $adminMail)
    {
    }

    /** @param  array{name:string,email:string,password:string,phone?:?string,company?:?string,position?:?string,taxId?:?string,countryCode?:?string,companyAddress?:?string}  $data */
    public function register(array $data, string $locale): User
    {
        $user = DB::transaction(function () use ($data, $locale) {
            $user = User::create([
                'name' => $data['name'],
                'email' => $data['email'],
                'password' => Hash::make($data['password']),
                'role' => User::ROLE_CUSTOMER,
                'status' => User::STATUS_PENDING,
                'locale' => in_array($locale, User::LOCALES, true) ? $locale : 'id',
                'email_verified_at' => null,
            ]);

            $country = Countries::normalize($data['countryCode'] ?? null);
            $user->profile()->create([
                'company' => $data['company'] ?? null,
                'position' => $data['position'] ?? null,
                'tax_id' => $data['taxId'] ?? null,
                'phone' => $data['phone'] ?? null,
                'market' => CustomerProfile::MARKET_LOCAL,
                'country_code' => Countries::has($country) ? $country : CustomerProfile::DEFAULT_COUNTRY,
                'company_address' => isset($data['companyAddress']) && trim((string) $data['companyAddress']) !== '' ? trim((string) $data['companyAddress']) : null,
            ]);

            return $user;
        });

        // Lonceng admin modul customers: ada pendaftaran yang menunggu persetujuan.
        $company = trim((string) ($data['company'] ?? ''));
        $this->inApp->admins(
            'customers',
            'admin.customer_registered',
            ['who' => $company !== '' ? $user->name.' ('.$company.')' : $user->name],
            '/admin/customers',
            ['customerId' => $user->id]
        );
        // Email verifikasi gagal terkirim (SMTP mati) tidak boleh menggagalkan pendaftaran: akun sudah dibuat dan
        // halaman login menyediakan "kirim ulang email verifikasi".
        try {
            $this->sendVerification($user);
        } catch (\Throwable $e) {
            Log::warning('verification email failed: '.$e->getMessage(), ['user' => $user->id]);
        }

        return $user;
    }

    public function sendVerification(User $user): void
    {
        $url = URL::temporarySignedRoute(
            'auth.verify-email',
            now()->addMinutes(self::VERIFY_TTL_MINUTES),
            ['id' => $user->id, 'hash' => $this->hashFor($user)]
        );

        Mail::to($user)->send(new VerifyEmail($user, $url, self::VERIFY_TTL_MINUTES));
    }

    // Hash email di URL: tautan lama tidak berlaku bila email user berubah.
    public function hashFor(User $user): string
    {
        return sha1($user->email);
    }

    /** Tandai terverifikasi bila hash cocok; true juga bila sudah terverifikasi sebelumnya (idempoten). */
    public function verify(User $user, string $hash): bool
    {
        if (! hash_equals($this->hashFor($user), $hash)) {
            return false;
        }

        if (! $user->hasVerifiedEmail()) {
            $user->forceFill(['email_verified_at' => now()])->save();
            // Email kini terbukti milik akun: permintaan RFQ/sampel tamu dengan email ini ditautkan (ASUMSI A-100).
            app(RequestTracker::class)->claimFor($user);
            // Email ke penerima jenis customers (ASUMSI A-115) dikirim setelah email terbukti milik pendaftar, bukan
            // saat formulir dikirim: pendaftaran palsu tidak bisa membanjiri kotak masuk tim atau kuota SMTP.
            $this->adminMail->deliver(
                $this->adminMail->forType(AdminMailRecipients::TYPE_CUSTOMERS),
                fn (?User $admin) => new CustomerRegisteredAdmin($user, $admin),
                'registration'
            );
        }

        return true;
    }

    // Selalu diam bila email tidak ada / sudah terverifikasi (tidak membocorkan keberadaan akun).
    public function resend(string $email): void
    {
        $user = User::customers()->where('email', strtolower(trim($email)))->first();

        if ($user && ! $user->hasVerifiedEmail()) {
            $this->sendVerification($user);
        }
    }
}
