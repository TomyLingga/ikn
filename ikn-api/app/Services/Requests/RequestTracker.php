<?php

namespace App\Services\Requests;

use App\Exceptions\ApiException;
use App\Models\QuoteRequest;
use App\Models\SampleRequest;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Pelacakan permintaan oleh pemohon (ASUMSI A-100): nomor + email PIC, atau token dari email. Hasil yang tidak cocok
 * selalu 404 tanpa membedakan "nomor tidak ada" dan "email salah". Permintaan tamu ditautkan ke akun customer
 * dengan email terverifikasi yang sama saat login atau verifikasi email (pola ChatService::claim; tidak ada yang dihapus).
 */
class RequestTracker
{
    /** @return array<string, class-string<QuoteRequest|SampleRequest>> prefix nomor => model */
    public static function models(): array
    {
        return [
            QuoteRequest::NUMBER_PREFIX => QuoteRequest::class,
            SampleRequest::NUMBER_PREFIX => SampleRequest::class,
        ];
    }

    /** @return class-string<QuoteRequest|SampleRequest>|null */
    public static function modelForNumber(string $number): ?string
    {
        $prefix = strtoupper(strtok(trim($number), '-') ?: '');

        return self::models()[$prefix] ?? null;
    }

    /**
     * @return QuoteRequest|SampleRequest
     *
     * @throws ApiException 404
     */
    public function byNumberAndEmail(string $number, string $email)
    {
        $number = strtoupper(trim($number));
        $class = self::modelForNumber($number);
        $found = $class
            ? $class::where('number', $number)->where('pic_email', strtolower(trim($email)))->first()
            : null;

        if (! $found) {
            throw ApiException::notFound(__('requests.not_found'));
        }

        return $found;
    }

    /**
     * @return QuoteRequest|SampleRequest
     *
     * @throws ApiException 404
     */
    public function byToken(string $token)
    {
        $token = trim($token);
        if ($token !== '' && strlen($token) <= 64) {
            foreach (self::models() as $class) {
                if ($found = $class::where('tracking_token', $token)->first()) {
                    return $found;
                }
            }
        }

        throw ApiException::notFound(__('requests.not_found'));
    }

    /**
     * Tautkan permintaan tamu (user_id null) yang email PIC-nya sama dengan email akun customer yang sudah
     * terverifikasi. Mengembalikan jumlah permintaan yang ditautkan.
     */
    public function claimFor(User $user): int
    {
        if (! $user->isCustomer() || ! $user->hasVerifiedEmail()) {
            return 0;
        }

        $email = strtolower(trim((string) $user->email));
        if ($email === '') {
            return 0;
        }

        return DB::transaction(function () use ($user, $email) {
            $count = 0;
            foreach (self::models() as $class) {
                $count += $class::whereNull('user_id')->where('pic_email', $email)->update(['user_id' => $user->id]);
            }

            return $count;
        });
    }
}
