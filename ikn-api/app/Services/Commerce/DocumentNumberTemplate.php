<?php

namespace App\Services\Commerce;

use Illuminate\Support\Carbon;

/**
 * Pola nomor invoice/proforma per kategori (ASUMSI A-113). Token: {urut} (nomor urut, minimal 3 digit: 001, 012, 123,
 * 1234), {romawi} (bulan Romawi I..XII), {bulan} (bulan dua digit), {tahun} (tahun empat digit). Teks lain boleh huruf,
 * angka, spasi, dan . / _ -.
 *
 * "Bingkai" (frame) = pola yang sudah dirender untuk satu periode dengan {urut} dibiarkan. Nomor urut berjalan per
 * bingkai: pola yang memuat token bulan mulai lagi dari 001 tiap bulan, pola tanpa token bulan berjalan per tahun.
 * Kelas ini murni (tanpa query); penerbitan nomor ada di InvoiceNumberGenerator.
 */
class DocumentNumberTemplate
{
    public const TOKENS = ['urut', 'romawi', 'bulan', 'tahun'];

    public const MONTH_TOKENS = ['romawi', 'bulan'];

    public const ROMAN_MONTHS = ['I', 'II', 'III', 'IV', 'V', 'VI', 'VII', 'VIII', 'IX', 'X', 'XI', 'XII'];

    /** Panjang kolom nomor (orders.invoice_number, order_proformas.doc_number). */
    public const MAX_RENDERED = 64;

    /** Panjang pola yang diterima form kategori. */
    public const MAX_TEMPLATE = 100;

    /** Digit minimum nomor urut. */
    public const PAD = 3;

    /** Nomor urut terpanjang yang diperhitungkan saat memeriksa panjang hasil (999999). */
    private const WORST_SEQUENCE_DIGITS = 6;

    /** Teks di luar token. */
    private const LITERAL = '#^[A-Za-z0-9/._ -]*$#';

    /**
     * Kode galat validasi (kunci lang commerce.number_template.*) atau null bila pola sah.
     */
    public static function error(?string $template): ?string
    {
        $template = (string) $template;
        if (trim($template) === '') {
            return 'required';
        }
        if (mb_strlen($template) > self::MAX_TEMPLATE) {
            return 'too_long';
        }
        preg_match_all('/\{([^{}]*)\}/', $template, $matches);
        foreach ($matches[1] as $token) {
            if (! in_array($token, self::TOKENS, true)) {
                return 'unknown_token';
            }
        }
        $literal = preg_replace('/\{(?:'.implode('|', self::TOKENS).')\}/', '', $template);
        if (str_contains($literal, '{') || str_contains($literal, '}')) {
            return 'unknown_token';
        }
        if (! preg_match(self::LITERAL, $literal)) {
            return 'invalid_characters';
        }
        if (substr_count($template, '{urut}') !== 1) {
            return 'sequence_count';
        }
        if (! str_contains($template, '{tahun}')) {
            return 'year_required';
        }
        // {urut} yang menempel ke angka (literal, {bulan}, {tahun}) membuat regex bingkai ikut menelan digit pola lain,
        // sehingga seri antarkategori bercampur (INV/{tahun}{urut} vs INV/{tahun}{bulan}{urut}).
        [$head, $tail] = explode('{urut}', strtr($template, ['{bulan}' => '12', '{tahun}' => '2026', '{romawi}' => 'XII']), 2);
        if (preg_match('/\d$/', $head) || preg_match('/^\d/', $tail)) {
            return 'sequence_separator';
        }
        if (self::worstLength($template) > self::MAX_RENDERED) {
            return 'too_long';
        }

        return null;
    }

    public static function hasMonth(string $template): bool
    {
        foreach (self::MONTH_TOKENS as $token) {
            if (str_contains($template, '{'.$token.'}')) {
                return true;
            }
        }

        return false;
    }

    /** Nomor lengkap untuk urutan dan tanggal (zona aplikasi). */
    public static function render(string $template, int $sequence, Carbon $date): string
    {
        return str_replace('{urut}', self::pad($sequence), self::frame($template, $date));
    }

    /** Bingkai periode: semua token kecuali {urut} dirender. */
    public static function frame(string $template, Carbon $date): string
    {
        $date = $date->copy()->setTimezone(config('app.timezone'));

        return strtr($template, [
            '{romawi}' => self::ROMAN_MONTHS[$date->month - 1],
            '{bulan}' => $date->format('m'),
            '{tahun}' => $date->format('Y'),
        ]);
    }

    /** Regex yang menangkap nomor urut dari nomor yang sudah terbit di bingkai ini (urut lama tanpa nol ikut cocok). */
    public static function regex(string $frame): string
    {
        [$head, $tail] = explode('{urut}', $frame, 2);

        return '#^'.preg_quote($head, '#').'(\d+)'.preg_quote($tail, '#').'$#';
    }

    /** Pola LIKE untuk menyaring kandidat sebelum regex. */
    public static function like(string $frame): string
    {
        [$head, $tail] = explode('{urut}', $frame, 2);
        $escape = fn (string $s) => str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $s);

        return $escape($head).'%'.$escape($tail);
    }

    public static function pad(int $sequence): string
    {
        return str_pad((string) max(1, $sequence), self::PAD, '0', STR_PAD_LEFT);
    }

    /**
     * Pola bawaan dari prefix lama (kategori lain dan order tanpa kategori): lokal P/{urut}/{romawi}/{tahun},
     * ekspor P/E/{urut}/{romawi}/{tahun}, proforma P/PI/E/{urut}/{romawi}/{tahun}.
     *
     * @return array{local: string, export: string, proforma: string}
     */
    public static function fromPrefix(string $prefix): array
    {
        $prefix = trim($prefix, '/ ');
        $head = $prefix === '' ? '' : $prefix.'/';

        return [
            'local' => $head.'{urut}/{romawi}/{tahun}',
            'export' => $head.'E/{urut}/{romawi}/{tahun}',
            'proforma' => $head.'PI/E/{urut}/{romawi}/{tahun}',
        ];
    }

    private static function worstLength(string $template): int
    {
        return mb_strlen(strtr($template, [
            '{urut}' => str_repeat('9', self::WORST_SEQUENCE_DIGITS),
            '{romawi}' => 'VIII',
            '{bulan}' => '12',
            '{tahun}' => '2026',
        ]));
    }
}
