<?php

// Permintaan penawaran harga (RFQ) dan permintaan sampel (ASUMSI A-100, A-101). Bukan rahasia; tidak diubah lewat admin.
return [
    // Jenis usaha pemohon. Kode disimpan di DB; `other` mewajibkan isian teks bebas (business_type_other).
    'business_types' => [
        'manufacturer' => ['id' => 'Manufaktur', 'en' => 'Manufacturer'],
        'distributor' => ['id' => 'Distributor / Trader', 'en' => 'Distributor / Trader'],
        'contractor' => ['id' => 'Kontraktor', 'en' => 'Contractor'],
        'plantation' => ['id' => 'Perkebunan', 'en' => 'Plantation'],
        'mining' => ['id' => 'Pertambangan', 'en' => 'Mining'],
        'government' => ['id' => 'Pemerintah / BUMN', 'en' => 'Government / SOE'],
        'other' => ['id' => 'Lainnya', 'en' => 'Other'],
    ],

    // Lampiran RFQ (gambar teknik, spesifikasi): PDF atau gambar, disk private.
    'attachment_max_kb' => 10240,
    'attachment_mimes' => ['application/pdf', 'image/jpeg', 'image/png', 'image/webp'],

    // Lampiran saat admin mengubah status (Delivery Order, packing list, AWB; ASUMSI A-112): paling banyak N berkas.
    // Tipe dan ukuran mengikuti lampiran order (ikn.commerce.attachment_mimes / attachment_max_kb, 10 MB per berkas).
    'status_attachment_max_files' => 3,

    // Batas jumlah baris produk per permintaan.
    'max_items' => 20,

    // Panjang token tautan pelacakan yang dikirim di email pemohon.
    'tracking_token_length' => 48,
];
