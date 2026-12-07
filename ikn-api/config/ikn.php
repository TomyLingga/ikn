<?php

// Pengaturan aplikasi IKN yang bukan rahasia. Nilai yang bisa diubah admin ada di tabel settings.
return [
    'frontend_url' => env('FRONTEND_URL', 'http://localhost:3000'),

    // Modul panel admin. Admin biasa dibatasi lewat users.permissions (array kode modul);
    // super_admin selalu punya semua modul.
    'modules' => [
        'dashboard' => ['id' => 'Dashboard', 'en' => 'Dashboard'],
        'cms' => ['id' => 'Halaman & Menu', 'en' => 'Pages & Menus'],
        'media' => ['id' => 'Media', 'en' => 'Media'],
        'news' => ['id' => 'Berita', 'en' => 'News'],
        'gallery' => ['id' => 'Galeri', 'en' => 'Gallery'],
        'certificates' => ['id' => 'Sertifikat', 'en' => 'Certificates'],
        'brochures' => ['id' => 'Brosur', 'en' => 'Brochures'],
        'wbs' => ['id' => 'Whistle Blowing System', 'en' => 'Whistle Blowing System'],
        'messages' => ['id' => 'Pesan Kontak', 'en' => 'Contact Messages'],
        'settings' => ['id' => 'Pengaturan', 'en' => 'Settings'],
        'users' => ['id' => 'Akun Admin', 'en' => 'Admin Accounts'],
        // Modul commerce (diaktifkan pada phase e-commerce).
        'orders' => ['id' => 'Order', 'en' => 'Orders'],
        'payments' => ['id' => 'Pembayaran', 'en' => 'Payments'],
        'products' => ['id' => 'Produk', 'en' => 'Products'],
        'categories' => ['id' => 'Kategori Produk', 'en' => 'Product Categories'],
        'stock' => ['id' => 'Stok', 'en' => 'Stock'],
        'customers' => ['id' => 'Customer', 'en' => 'Customers'],
        'chat' => ['id' => 'Live Chat', 'en' => 'Live Chat'],
        'shipping' => ['id' => 'Ongkir', 'en' => 'Shipping'],
        'vouchers' => ['id' => 'Voucher', 'en' => 'Vouchers'],
        'fees' => ['id' => 'Biaya Tambahan', 'en' => 'Fees'],
        'bank_accounts' => ['id' => 'Rekening Bank', 'en' => 'Bank Accounts'],
        'payment_methods' => ['id' => 'Metode Bayar', 'en' => 'Payment Methods'],
        'reports' => ['id' => 'Laporan', 'en' => 'Reports'],
        'audit' => ['id' => 'Audit Log', 'en' => 'Audit Log'],
    ],

    'cms' => [
        // Halaman bawaan yang dirujuk route FE: slug tidak boleh diubah/dihapus dari admin.
        // Halaman bawaan (punya rute statis di FE): sertifikat/pelanggan/reach/whistleblowing kini section di
        // keberlanjutan, unduhan section di bisnis (2026-09-29).
        'protected_pages' => ['home', 'tentang', 'bisnis', 'kualitas', 'media', 'berita', 'galeri', 'keberlanjutan', 'kemitraan', 'kontak'],
    ],

    'media' => [
        // Batas ukuran (KB) dan mime yang diizinkan per jenis unggahan.
        'image_max_kb' => 5120,
        // Dokumen hanya PDF, maks. 10 MB (permintaan pemilik 2026-10-03).
        'document_max_kb' => 10240,
        'image_mimes' => ['image/jpeg', 'image/png', 'image/webp', 'image/gif', 'image/svg+xml'],
        'document_mimes' => ['application/pdf'],
        // Video pendek untuk kepala halaman (slideshow); disajikan langsung dari disk public.
        'video_max_kb' => 102400, // 100 MB (permintaan pemilik 2026-10-03)
        'video_mimes' => ['video/mp4', 'video/webm'],
        'collections' => ['general', 'hero', 'gallery', 'news', 'certificates', 'brochures', 'logos', 'documents', 'wbs', 'help-guide', 'products', 'categories', 'qris', 'payment-proofs', 'order-attachments', 'chat-attachments'],
    ],

    // ---- Commerce (phase e-commerce) ----
    'commerce' => [
        // Bukti bayar (disk private): jpg/png/pdf ≤ 5 MB (kontrak bagian 9).
        'proof_max_kb' => 5120,
        'proof_mimes' => ['image/jpeg', 'image/png', 'application/pdf'],
        // Lampiran order dari admin (faktur pajak, surat jalan): dokumen PDF atau gambar ≤ 10 MB, disk private (ASUMSI A-74).
        'attachment_max_kb' => 10240,
        'attachment_mimes' => ['application/pdf', 'image/jpeg', 'image/png', 'image/webp'],
        // Sisa waktu minimum (jam) setelah bukti ditolak agar customer sempat unggah ulang (ASUMSI A-77).
        'reupload_grace_hours' => 12,
        // Jeda minimum (jam) antara dua pengingat termin yang dikirim admin secara manual (ASUMSI A-97).
        'installment_reminder_cooldown_hours' => 12,
        // Default settings commerce (tabel settings, grup "commerce"); admin mengubah lewat /admin/settings.
        'defaults' => [
            'payment_due_hours' => 24,
            'unique_code_enabled' => true,
            'tax_rate' => 11,
            'price_includes_tax' => true,
            'auto_complete_days' => 7,
            'reminder_hours_before_due' => 2,
            // Invoice: {prefix}/{urut per bulan}/{bulan Romawi}/{tahun}, mis. PMS/X/INV/RA/77/IV/2026 (format klien).
            'invoice_prefix' => 'PMS/X/INV/RA',
            'invoice_signer_name' => 'Amalia Nasution',
            'invoice_signer_title' => 'SEVP Operation',
            'invoice_cc' => 'ATU, File',
            // Jarak jalan ≈ jarak garis lurus × faktor ini (tanpa layanan rute eksternal). Titik asal ongkir dan titik
            // ambil Loco = tabel factory_locations (ASUMSI A-90, bawaan FactoryLocationSeeder::rows()).
            'shipping_road_factor' => 1.3,
            // Ekspor (ASUMSI A-86): pajak term FOB/CIF (bawaan 0, PPN tidak dikenakan) dan batas bayar order USD (5 hari).
            'export_tax_rate' => 0,
            'export_payment_due_hours' => 120,
            // Penawaran ongkir CIF (ASUMSI A-89): penawaran admin berlaku 7 hari; order tanpa kesepakatan 30 hari dibatalkan otomatis.
            'freight_quote_valid_days' => 7,
            'freight_quote_max_days' => 30,
            // Penawaran harga RFQ (ASUMSI A-106): berlaku 14 hari bila admin tidak mengisi tanggal, paling lama 60 hari.
            'rfq_offer_valid_days' => 14,
            'rfq_offer_max_days' => 60,
            // 2026-11-30: voucher di order penawaran dan order dari dua pabrik tetap boleh secara bawaan (perilaku lama).
            'rfq_offer_allow_voucher' => true,
            'allow_multi_factory_orders' => true,
            // Termin pembayaran (ASUMSI A-97): pengingat 3 hari sebelum jatuh tempo, lalu tiap 3 hari selama terlambat.
            'installment_remind_before_days' => 3,
            'installment_remind_overdue_days' => 3,
        ],
        'order_number_prefix' => 'IKN',
    ],

    // Kerangka payment gateway (ASUMSI A-15: Xendit). Nilai rahasia hanya dari .env; kosong = non-aktif.
    'gateways' => [
        'xendit' => [
            'base_url' => env('XENDIT_BASE_URL', 'https://api.xendit.co'),
            'secret_key' => env('XENDIT_SECRET_KEY'),
            'callback_token' => env('XENDIT_CALLBACK_TOKEN'),
        ],
    ],

    // Proxy geocoding Nominatim (OSM): cache + rate limit 1 req/detik ke upstream (KEPUTUSAN akun & alamat).
    'nominatim' => [
        'base_url' => env('NOMINATIM_BASE_URL', 'https://nominatim.openstreetmap.org'),
        'user_agent' => env('NOMINATIM_USER_AGENT', 'IKN-Web/1.0 (+http://localhost; it@example.com)'),
        'search_cache_days' => 7,
        'reverse_cache_days' => 30,
    ],

    // Tile peta (ASUMSI A-98). Penyedia dipilih admin di Pengaturan Situs kartu "Peta" (settings grup maps);
    // `default` di bawah = tile bawaan tanpa API key dan cadangan bila penyedia lain gagal. Nilainya wajib sama
    // dengan DEFAULT_MAP_TILES di ikn-fe/lib/map-tiles.ts. `attribution` adalah HTML (dipasang Leaflet apa adanya).
    'maps' => [
        'default' => [
            'street' => [
                'url' => 'https://tile.openstreetmap.org/{z}/{x}/{y}.png',
                'attribution' => '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors',
                'max_zoom' => 19,
            ],
            'satellite' => [
                'url' => 'https://server.arcgisonline.com/ArcGIS/rest/services/World_Imagery/MapServer/tile/{z}/{y}/{x}',
                'attribution' => 'Tiles &copy; Esri &mdash; Source: Esri, Maxar, Earthstar Geographics',
                'max_zoom' => 19,
            ],
            // Nama jalan/tempat di atas citra satelit (lapisan transparan).
            'satellite_labels' => [
                'url' => 'https://server.arcgisonline.com/ArcGIS/rest/services/Reference/World_Boundaries_and_Places/MapServer/tile/{z}/{y}/{x}',
                'attribution' => '',
                'max_zoom' => 19,
            ],
        ],
        // Google Maps Platform, Map Tiles API (2D tiles). Token sesi dibuat di server dan disimpan di cache sampai
        // `session_margin_seconds` sebelum kedaluwarsa. language/region menentukan bahasa label pada tile.
        'google' => [
            'base_url' => env('GOOGLE_TILES_BASE_URL', 'https://tile.googleapis.com'),
            'language' => env('GOOGLE_TILES_LANGUAGE', 'id-ID'),
            'region' => env('GOOGLE_TILES_REGION', 'ID'),
            'timeout' => 10,
            'session_margin_seconds' => 86400,
            'max_zoom' => ['street' => 22, 'satellite' => 19, 'hybrid' => 19],
        ],
        // Lama cache respons GET /geo/map-config (detik). Saat penyedia gagal, tile bawaan disajikan dan penyedia
        // dicoba lagi setelah `fallback_cache_seconds`.
        'config_cache_seconds' => 21600,
        'fallback_cache_seconds' => 300,
        'probe_timeout' => 8,
    ],

    // Web service kurs JISDOR Bank Indonesia (ASMX, XML DataSet). Server menolak koneksi tanpa User-Agent jelas (ASUMSI A-84).
    'jisdor' => [
        'base_url' => env('JISDOR_BASE_URL', 'https://www.bi.go.id/biwebservice/wskursbi.asmx'),
        'user_agent' => env('JISDOR_USER_AGENT', 'IKN-Web/1.0 (+http://localhost; it@example.com)'),
        'timeout' => 15,
    ],

    'wbs' => [
        'attachment_max_kb' => 10240,
        'attachment_mimes' => ['application/pdf', 'image/jpeg', 'image/png'],
    ],

    // Live chat (ASUMSI A-99): lama pengirim boleh mengedit atau menarik pesannya sendiri, dalam detik. 0 = dimatikan.
    'chat' => [
        'edit_window_seconds' => (int) env('CHAT_EDIT_WINDOW_SECONDS', 60),
        // Lampiran chat (ASUMSI A-104): satu berkas per pesan. Batas ukuran = setting chat.attachment_max_kb (Pengaturan
        // Situs); nilai ini cadangan bila setting belum pernah disimpan.
        'attachment_max_kb' => 5120,
        'attachment_mimes' => ['image/jpeg', 'image/png', 'image/webp', 'application/pdf'],
        // Lampiran dari tamu (tanpa akun, hosting produksi berdisk kecil): pesan berberkas dibatasi per menit per IP
        // dan per percakapan, plus kuota 24 jam per percakapan (jumlah berkas dan total ukuran).
        'guest_attachments_per_minute' => 5,
        'guest_daily_attachment_count' => 20,
        'guest_daily_attachment_kb' => 51200,
        // Semua percakapan tamu dari satu IP (tamu bisa membuka percakapan baru): berkas per 24 jam.
        'guest_daily_attachments_per_ip' => 40,
    ],

    'seed' => [
        'super_admin_email' => env('SEED_SUPER_ADMIN_EMAIL', 'superadmin@ptikn.com'),
        'super_admin_password' => env('SEED_SUPER_ADMIN_PASSWORD', 'password'),
        // false (server produksi): seeder hanya mengisi data dasar: satu super admin, konten situs, katalog, tabel
        // acuan. Tanpa akun contoh, pesanan, stok awal, ulasan, voucher, rekening bank, biaya, dan tarif ongkir contoh.
        'demo' => (bool) env('SEED_DEMO', true),
    ],
];
