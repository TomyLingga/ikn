<?php

use Database\Seeders\CatalogSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// Prefix invoice kategori Resiprene = "RES" (keputusan pemilik 2026-11-30, ASUMSI A-102). Hanya bila prefixnya masih
// kosong, jadi isian admin tidak ditimpa. Barang karet tetap memakai prefix umum (setting commerce invoice_prefix).
// Invoice yang sudah terbit tidak berubah.
class SetResipreneInvoicePrefix extends Migration
{
    public function up(): void
    {
        DB::table('categories')
            ->where('slug', 'resiprene')
            ->where(fn ($q) => $q->whereNull('invoice_prefix')->orWhere('invoice_prefix', ''))
            ->update(['invoice_prefix' => CatalogSeeder::RESIPRENE_INVOICE_PREFIX, 'updated_at' => now()]);
    }

    public function down(): void
    {
        DB::table('categories')
            ->where('slug', 'resiprene')
            ->where('invoice_prefix', CatalogSeeder::RESIPRENE_INVOICE_PREFIX)
            ->update(['invoice_prefix' => null, 'updated_at' => now()]);
    }
}
