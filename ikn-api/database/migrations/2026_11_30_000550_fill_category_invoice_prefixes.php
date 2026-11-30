<?php

use Database\Seeders\CatalogSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// Prefix invoice kini wajib per kategori (2026-11-30, A-102): pengaturan checkout tidak lagi punya prefix umum.
// Berjalan SESUDAH 2026_11_30_000540 (Resiprene = RES), jadi hanya kategori lain yang masih kosong diisi dengan setting
// commerce invoice_prefix yang berlaku saat ini (bawaan config ikn.commerce.defaults, mis. PMS/X/INV/RA). Setting itu tetap
// disimpan sebagai cadangan internal untuk order tanpa kategori. down(): kategori yang prefixnya sama dengan setting umum
// dikosongkan lagi (kecuali Resiprene, yang diurus migrasi 000540).
class FillCategoryInvoicePrefixes extends Migration
{
    public function up(): void
    {
        $prefix = $this->globalPrefix();
        if ($prefix === '') {
            return;
        }

        DB::table('categories')
            ->where(fn ($q) => $q->whereNull('invoice_prefix')->orWhere('invoice_prefix', ''))
            ->update(['invoice_prefix' => $prefix, 'updated_at' => now()]);
    }

    public function down(): void
    {
        $prefix = $this->globalPrefix();
        if ($prefix === '') {
            return;
        }

        DB::table('categories')
            ->where('invoice_prefix', $prefix)
            ->where('slug', '!=', 'resiprene')
            ->update(['invoice_prefix' => null, 'updated_at' => now()]);
    }

    private function globalPrefix(): string
    {
        $raw = DB::table('settings')->where('key', 'commerce.invoice_prefix')->value('value');
        $value = $raw === null ? null : json_decode($raw, true);
        if (! is_string($value) || trim($value, '/ ') === '') {
            $value = (string) config('ikn.commerce.defaults.invoice_prefix', CatalogSeeder::RUBBER_ARTICLES_INVOICE_PREFIX);
        }

        return mb_substr(trim($value, '/ '), 0, 40);
    }
}
