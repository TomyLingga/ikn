<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

// Seeder demo idempoten: aman dijalankan berulang, tidak menimpa konten yang sudah diubah admin.
class DatabaseSeeder extends Seeder
{
    public function run()
    {
        // SEED_DEMO=false (produksi): hanya data dasar. Seeder bertanda "demo" dilewati, dan seeder campuran
        // (UserSeeder, CatalogSeeder, CommerceConfigSeeder) melewati bagian contohnya sendiri.
        $demo = (bool) config('ikn.seed.demo');

        $this->call(array_values(array_filter([
            UserSeeder::class,
            SettingSeeder::class,
            MediaSeeder::class,
            MenuSeeder::class,
            ContentSeeder::class,
            CmsPageSeeder::class,
            // Commerce (phase e-commerce): urutan mengikuti ketergantungan data.
            RegionSeeder::class,         // wilayah Kemendagri (regions)
            $demo ? CustomerSeeder::class : null,       // demo: customer aktif + pending + alamat
            FactoryLocationSeeder::class, // lokasi pabrik (Tanjung Morawa, Sei Bamban); sebelum katalog yang merujuknya
            CatalogSeeder::class,        // kategori, produk, gambar; demo: stok awal (ledger), ulasan
            CommerceConfigSeeder::class, // metode bayar, settings commerce; demo: rekening, fee, zona/tarif ongkir, voucher
            DeliveryTermSeeder::class,   // cara serah terima (Loco aktif, Franco nonaktif, FOB, CIF)
            PaymentTermSeeder::class,    // syarat pembayaran ekspor (T/T di muka, 30/70 terhadap B/L)
            $demo ? CommerceDemoSeeder::class : null,   // demo: order di berbagai status + payment
            ContactCategorySeeder::class, // kategori pesan kontak bawaan (A-114); sebelum pesan kontak demo
            $demo ? DemoCasesSeeder::class : null,      // demo: WBS, pesan kontak, stok rendah/habis, audit log
            $demo ? RequestDemoSeeder::class : null,    // demo: permintaan penawaran (RFQ) dan sampel (A-100, A-101)
            $demo ? RfqOfferDemoSeeder::class : null,   // demo: penawaran harga RFQ (A-106)
        ])));
    }
}
