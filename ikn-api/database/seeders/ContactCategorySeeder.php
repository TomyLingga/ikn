<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Kategori pesan kontak bawaan (keputusan pemilik 2026-12-02, ASUMSI A-114). Dipakai seeder dan migrasi data
 * `2026_12_02_000320_seed_contact_categories` (pola A-59), jadi DB yang sudah terisi mendapat isi yang sama.
 * Idempoten: kategori yang slug-nya sudah ada tidak disentuh, sehingga suntingan admin tidak tertimpa.
 */
class ContactCategorySeeder extends Seeder
{
    public const SLUG_QUOTE = 'penawaran-harga';
    public const SLUG_DEFAULT = 'lainnya';

    public function run(): void
    {
        self::ensureDefaults();
    }

    /** @return array<int, array{slug:string,name:array,help_text?:array,help_url?:string,help_link_label?:array,is_default?:bool}> */
    public static function defaults(): array
    {
        return [
            [
                'slug' => self::SLUG_QUOTE,
                'name' => ['id' => 'Penawaran harga dan pembelian', 'en' => 'Price quotes and purchasing'],
                'help_text' => [
                    'id' => 'Untuk penawaran harga resmi, isi formulir permintaan penawaran agar tim penjualan menerima data produk dan jumlah yang Anda butuhkan.',
                    'en' => 'For a formal price quote, fill in the quote request form so our sales team receives the products and quantities you need.',
                ],
                'help_url' => '/permintaan/penawaran',
                'help_link_label' => ['id' => 'Buka formulir permintaan penawaran', 'en' => 'Open the quote request form'],
            ],
            ['slug' => 'informasi-produk', 'name' => ['id' => 'Informasi produk dan teknis', 'en' => 'Product and technical information']],
            ['slug' => 'kemitraan', 'name' => ['id' => 'Kemitraan dan kerja sama', 'en' => 'Partnership and cooperation']],
            ['slug' => 'rekrutmen', 'name' => ['id' => 'Rekrutmen dan karier', 'en' => 'Recruitment and careers']],
            ['slug' => 'vendor-pengadaan', 'name' => ['id' => 'Vendor dan pengadaan', 'en' => 'Vendors and procurement']],
            ['slug' => 'media-humas', 'name' => ['id' => 'Media dan humas', 'en' => 'Media and public relations']],
            ['slug' => 'keluhan-pelanggan', 'name' => ['id' => 'Keluhan pelanggan', 'en' => 'Customer complaints']],
            ['slug' => self::SLUG_DEFAULT, 'name' => ['id' => 'Lainnya', 'en' => 'Other'], 'is_default' => true],
        ];
    }

    /**
     * Tambah kategori bawaan yang belum ada dan pastikan tepat satu kategori bawaan (is_default). Memakai query
     * builder (bukan model) agar aman dipanggil dari migrasi.
     */
    public static function ensureDefaults(): void
    {
        $now = now();
        $json = fn ($value) => $value === null ? null : json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $existing = DB::table('contact_categories')->pluck('slug')->all();
        $order = (int) DB::table('contact_categories')->max('sort_order');
        $hasDefault = DB::table('contact_categories')->where('is_default', true)->exists();

        foreach (self::defaults() as $row) {
            if (in_array($row['slug'], $existing, true)) {
                continue;
            }
            $default = ! $hasDefault && ! empty($row['is_default']);
            DB::table('contact_categories')->insert([
                'slug' => $row['slug'],
                'name' => $json($row['name']),
                'help_text' => $json($row['help_text'] ?? null),
                'help_url' => $row['help_url'] ?? null,
                'help_link_label' => $json($row['help_link_label'] ?? null),
                'emails' => '[]',
                'is_active' => true,
                'is_default' => $default,
                'sort_order' => ++$order,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            $hasDefault = $hasDefault || $default;
        }

        // Kategori "lainnya" sudah ada tetapi belum ada bawaan (mis. dibuat manual): jadikan bawaan dan aktifkan.
        if (! $hasDefault) {
            DB::table('contact_categories')->where('slug', self::SLUG_DEFAULT)->update(['is_default' => true, 'is_active' => true]);
        }
    }
}
