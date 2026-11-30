<?php

namespace App\Services\Account;

use App\Exceptions\ApiException;
use App\Mail\Account\PasswordChangedByAdmin;
use App\Mail\Account\ResetPassword;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\PersonalAccessToken;

// Admin mengatur ulang kata sandi customer (ASUMSI A-108): kirim tautan reset (broker yang sama dengan lupa kata sandi)
// atau set kata sandi baru. Kata sandi tidak pernah dikembalikan, dicatat, atau dikirim lewat email.
class CustomerPasswordService
{
    /**
     * Kirim tautan reset lewat broker `users` (tabel password_resets, email ResetPassword varian admin).
     * Semua status customer boleh, sama seperti alur lupa kata sandi. 429 bila tautan dibuat < auth.passwords.users.throttle detik lalu.
     *
     * @return int masa berlaku tautan (menit)
     */
    public function sendResetLink(User $customer): int
    {
        $broker = Password::broker();

        if ($broker->getRepository()->recentlyCreatedToken($customer)) {
            throw new ApiException(429, 'TOO_MANY_REQUESTS', __('account.admin_reset_link_throttled'));
        }

        $token = $broker->createToken($customer);
        Mail::to($customer)->send(new ResetPassword($customer, $token, true));

        return (int) config('auth.passwords.users.expire', 60);
    }

    /**
     * Ganti kata sandi, cabut semua sesi web + token Sanctum + remember me, hapus tautan reset yang masih berlaku,
     * lalu kirim email pemberitahuan (tanpa kata sandi). requireChange = customer wajib mengganti kata sandi saat masuk
     * berikutnya (users.must_change_password; API ber-auth lain 403 PASSWORD_CHANGE_REQUIRED sampai diganti).
     *
     * @return array{sessionsRevoked: int, tokensRevoked: int, mustChangePassword: bool}
     */
    public function setPassword(User $customer, string $password, bool $requireChange = true): array
    {
        $result = DB::transaction(function () use ($customer, $password, $requireChange) {
            // remember_token baru = cookie "ingat saya" lama tidak cocok lagi.
            $customer->forceFill([
                'password' => Hash::make($password),
                'remember_token' => Str::random(60),
                'must_change_password' => $requireChange,
            ])->save();

            $tokens = $customer->tokens()->delete();
            $sessions = $this->revokeSessions($customer);
            Password::broker()->deleteToken($customer);

            return ['sessionsRevoked' => $sessions, 'tokensRevoked' => (int) $tokens, 'mustChangePassword' => $requireChange];
        });

        Mail::to($customer)->send(new PasswordChangedByAdmin($customer, now(), $requireChange));

        return $result;
    }

    /**
     * Customer menyelesaikan kewajiban ganti kata sandi (PUT /customer/password/required-change). Tidak meminta kata sandi
     * saat ini: rute hanya terbuka selama flag aktif, dan flag hanya bisa dipenuhi lewat login dengan kata sandi dari admin
     * (remember me sudah dicabut saat admin menyetelnya). 409 PASSWORD_CHANGE_NOT_REQUIRED bila flag tidak aktif.
     * Sesi/token lain dicabut lewat changeOwnPassword().
     *
     * @return array{sessionsRevoked: int, tokensRevoked: int}
     */
    public function completeRequiredChange(User $customer, string $password, ?string $currentSessionId = null): array
    {
        if (! $customer->mustChangePassword()) {
            throw new ApiException(409, 'PASSWORD_CHANGE_NOT_REQUIRED', __('account.password_change_not_required'));
        }

        $this->assertDiffers($customer, $password);

        return $this->changeOwnPassword($customer, $password, $currentSessionId);
    }

    /**
     * Customer mengganti kata sandinya sendiri (wajib ganti atau PUT /customer/profile/password): hash baru, flag wajib
     * ganti mati, remember_token baru (cookie "ingat saya" di semua perangkat, termasuk perangkat ini, tidak berlaku lagi),
     * lalu semua sesi web dan token Sanctum lain dicabut. Sesi atau token yang dipakai request ini tetap hidup, jadi
     * customer tidak perlu masuk ulang. Tautan reset yang belum dipakai ikut dihapus.
     *
     * @return array{sessionsRevoked: int, tokensRevoked: int}
     */
    public function changeOwnPassword(User $user, string $password, ?string $currentSessionId = null): array
    {
        return DB::transaction(function () use ($user, $password, $currentSessionId) {
            $user->forceFill([
                'password' => Hash::make($password),
                'remember_token' => Str::random(60),
                'must_change_password' => false,
            ])->save();

            $current = $user->currentAccessToken();
            $tokens = $user->tokens()
                ->when($current instanceof PersonalAccessToken, fn ($q) => $q->whereKeyNot($current->getKey()))
                ->delete();
            $sessions = $this->revokeSessions($user, $currentSessionId);
            Password::broker()->deleteToken($user);

            return ['sessionsRevoked' => $sessions, 'tokensRevoked' => (int) $tokens];
        });
    }

    /** Kata sandi baru tidak boleh sama dengan kata sandi yang sedang berlaku (yang diset admin). 422 pada field password. */
    public function assertDiffers(User $user, string $password): void
    {
        if (Hash::check($password, (string) $user->password)) {
            throw ValidationException::withMessages(['password' => [__('account.password_must_differ')]]);
        }
    }

    // Sesi web hanya bisa dicabut dari server bila SESSION_DRIVER=database (dev dan produksi); driver lain ditulis ke log.
    // $exceptSessionId = sesi request ini (customer yang mengganti kata sandinya sendiri tetap masuk).
    private function revokeSessions(User $customer, ?string $exceptSessionId = null): int
    {
        if (config('session.driver') !== 'database') {
            Log::warning('Customer sessions not revoked: session driver is not database.', ['user_id' => $customer->id]);

            return 0;
        }

        return DB::connection(config('session.connection'))
            ->table(config('session.table', 'sessions'))
            ->where('user_id', $customer->id)
            ->when($exceptSessionId, fn ($q) => $q->where('id', '!=', $exceptSessionId))
            ->delete();
    }
}
