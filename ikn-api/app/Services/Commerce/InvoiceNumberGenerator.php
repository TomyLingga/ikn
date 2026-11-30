<?php

namespace App\Services\Commerce;

use App\Models\Category;
use App\Models\Order;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Nomor invoice format klien: {prefix}/{urut}/{bulan Romawi}/{tahun}, mis. PMS/X/INV/RA/77/IV/2026
 * (ASUMSI A-7 diperbarui 2026-10-01). Urutan dimulai dari 1 tiap bulan (tanpa nol di depan).
 *
 * ASUMSI A-102 (2026-11-30): prefix dari kategori produk order (`categories.invoice_prefix`, order hanya berisi satu
 * kategori); kategori tanpa prefix memakai setting commerce `invoice_prefix`. Urutan bulanan berjalan per prefix, jadi
 * dua kategori dengan prefix berbeda masing-masing mulai dari 1. Invoice yang sudah terbit tidak pernah diubah.
 * Diterbitkan saat order paid; dipanggil di dalam transaksi (advisory lock per prefix sampai transaksi selesai).
 */
class InvoiceNumberGenerator
{
    public const LOCK_KEY = 'invoice_number';

    public const ROMAN_MONTHS = ['I', 'II', 'III', 'IV', 'V', 'VI', 'VII', 'VIII', 'IX', 'X', 'XI', 'XII'];

    public function __construct(private CommerceSettings $settings)
    {
    }

    /** Nomor invoice untuk order ini: prefix kategori order (bila ada) atau prefix umum. */
    public function forOrder(Order $order, ?Carbon $date = null): string
    {
        $category = $order->category_id ? Category::find($order->category_id) : null;

        return $this->next($date, $category?->invoicePrefix());
    }

    /** Prefix yang berlaku: prefix yang diberikan, atau setting commerce `invoice_prefix` bila kosong. */
    public function prefixFor(?string $prefix): string
    {
        $prefix = trim((string) $prefix, '/ ');

        return $prefix !== '' ? $prefix : trim((string) $this->settings->get('invoice_prefix'), '/ ');
    }

    /** @param  string|null  $prefix  prefix kategori; null/kosong = setting commerce `invoice_prefix` */
    public function next(?Carbon $date = null, ?string $prefix = null): string
    {
        $date = ($date ?? now())->copy()->setTimezone(config('app.timezone'));
        $suffix = '/'.self::ROMAN_MONTHS[$date->month - 1].'/'.$date->format('Y');
        $prefix = $this->prefixFor($prefix);
        $head = $prefix === '' ? '' : $prefix.'/';

        // Satu kunci per prefix: penerbitan dengan prefix sama berjalan berurutan, prefix lain tidak menunggu.
        DB::statement('SELECT pg_advisory_xact_lock(hashtext(?))', [self::LOCK_KEY.':'.$prefix]);

        // Urutan bulan ini = nomor terbesar berbentuk {prefix}/{n}/{Romawi}/{tahun} untuk prefix ini saja.
        $like = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $head).'%'.$suffix;
        $pattern = '#^'.preg_quote($head, '#').'(\d+)'.preg_quote($suffix, '#').'$#';
        $sequence = 0;
        foreach (Order::where('invoice_number', 'like', $like)->pluck('invoice_number') as $existing) {
            if (preg_match($pattern, $existing, $m)) {
                $sequence = max($sequence, (int) $m[1]);
            }
        }

        return $head.($sequence + 1).$suffix;
    }
}
