<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Prefix invoice kategori dan prefix umum boleh 40 karakter (ASUMSI A-102), sedangkan orders.invoice_number masih
 * varchar(32): prefix panjang membuat penerbitan invoice saat order paid gagal (SQLSTATE 22001). Nomor terpanjang =
 * prefix 40 + "/" + urutan + "/VIII/2026", jadi 64 cukup. Hanya orders yang menyimpan nomor invoice.
 */
class WidenOrdersInvoiceNumber extends Migration
{
    public function up()
    {
        DB::statement('ALTER TABLE orders ALTER COLUMN invoice_number TYPE varchar(64)');
    }

    /**
     * Dipersempit lagi hanya bila semua nomor muat di 32 karakter. Memotong nomor invoice yang sudah terbit akan
     * mengubah dokumen resmi (dan bisa bentrok dengan indeks unik), jadi kalau ada yang lebih panjang kolom dibiarkan 64.
     */
    public function down()
    {
        $tooLong = DB::table('orders')->whereRaw('char_length(invoice_number) > 32')->exists();
        if (! $tooLong) {
            DB::statement('ALTER TABLE orders ALTER COLUMN invoice_number TYPE varchar(32)');
        }
    }
}
