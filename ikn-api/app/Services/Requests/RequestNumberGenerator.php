<?php

namespace App\Services\Requests;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Nomor permintaan {PREFIX}-YYYYMM-NNNN berurutan per bulan per jenis (RFQ, SMP; ASUMSI A-100). Wajib dipanggil di
 * dalam transaksi: pg_advisory_xact_lock per prefix menahan permintaan paralel sampai transaksi pemanggil selesai
 * (pola WbsCodeGenerator). Kolom number juga unique sebagai pengaman terakhir.
 */
class RequestNumberGenerator
{
    public function next(string $prefix, string $table, ?Carbon $date = null): string
    {
        $date = ($date ?? now())->copy()->setTimezone(config('app.timezone'));
        $head = strtoupper($prefix).'-'.$date->format('Ym').'-';

        DB::statement('SELECT pg_advisory_xact_lock(hashtext(?))', ['request_number:'.strtoupper($prefix)]);

        $last = DB::table($table)->where('number', 'like', $head.'%')
            // Urutan panjang dulu: setelah -9999 nomor -10000 lebih kecil secara leksikal daripada -9999.
            ->orderByRaw('char_length(number) desc')->orderByDesc('number')->value('number');
        $sequence = $last ? ((int) substr($last, strlen($head))) + 1 : 1;

        return $head.str_pad((string) $sequence, 4, '0', STR_PAD_LEFT);
    }
}
