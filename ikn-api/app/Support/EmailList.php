<?php

namespace App\Support;

/**
 * Daftar alamat email dari form admin (penerima notifikasi, email kategori pesan kontak): dirapikan dengan cara
 * yang sama di semua tempat. Menerima array atau teks dipisah koma, titik koma, spasi, atau baris baru.
 */
final class EmailList
{
    public const MAX = 10;

    /**
     * Trim, huruf kecil, buang yang kosong dan yang ganda. Tidak memvalidasi bentuk alamat.
     *
     * @param  mixed  $value
     * @return string[]
     */
    public static function tidy($value): array
    {
        if (is_string($value)) {
            $value = preg_split('/[\s,;]+/', $value) ?: [];
        }
        if (! is_array($value)) {
            return [];
        }

        $out = [];
        foreach ($value as $email) {
            $email = is_scalar($email) ? strtolower(trim((string) $email)) : '';
            if ($email !== '') {
                $out[$email] = true;
            }
        }

        return array_map('strval', array_keys($out));
    }

    /** Alamat pertama yang bukan email valid, atau null bila semua valid. */
    public static function firstInvalid(array $emails): ?string
    {
        foreach ($emails as $email) {
            if (mb_strlen($email) > 190 || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
                return $email;
            }
        }

        return null;
    }
}
