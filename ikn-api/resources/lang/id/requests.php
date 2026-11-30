<?php

// Permintaan penawaran harga (RFQ) dan permintaan sampel (ASUMSI A-100, A-101).
return [
    'kind' => [
        'rfq' => 'Permintaan penawaran',
        'sample' => 'Permintaan sampel',
    ],

    'status' => [
        'rfq' => [
            'new' => 'Baru',
            'in_progress' => 'Diproses',
            'quoted' => 'Penawaran dikirim',
            'accepted' => 'Penawaran disetujui',
            'ordered' => 'Sudah dipesan',
            'closed' => 'Selesai',
            'cancelled' => 'Dibatalkan',
        ],
        'sample' => [
            'new' => 'Baru',
            'approved' => 'Disetujui',
            'rejected' => 'Ditolak',
            'shipped' => 'Dikirim',
            'delivered' => 'Diterima',
            'cancelled' => 'Dibatalkan',
        ],
        'contact' => [
            'new' => 'Baru',
            'in_progress' => 'Diproses',
            'done' => 'Selesai',
        ],
    ],

    'payer' => [
        'ikn' => 'Ditanggung PT IKN',
        'customer' => 'Ditanggung pemohon',
    ],

    'received' => 'Permintaan :number sudah kami terima. Tautan pelacakan dikirim ke email Anda.',
    'not_found' => 'Permintaan tidak ditemukan. Periksa nomor dan email yang Anda masukkan.',
    'invalid_transition' => 'Status tidak bisa diubah dari :from ke :to.',
    'region_invalid' => 'Pilih provinsi dan kabupaten/kota dari daftar.',
    'product_invalid' => 'Produk tidak ditemukan atau tidak ditampilkan.',
    'no_attachment' => 'Permintaan ini tidak punya lampiran.',

    'mail' => [
        'track_button' => 'Lihat permintaan',
        'track_hint' => 'Simpan email ini. Tautan di bawah membuka permintaan Anda kapan saja, tanpa perlu login.',
        'open_admin' => 'Buka di panel admin',
        'received' => [
            'subject' => ':kind :number diterima',
            'intro' => 'Terima kasih. Kami sudah menerima :kind Anda dengan nomor :number. Tim kami akan meninjaunya dan mengabari Anda lewat email.',
        ],
        'status' => [
            'subject' => 'Permintaan :number: :status',
            'intro' => [
                'default' => 'Status permintaan :number sekarang: :status.',
                'rfq' => [
                    'in_progress' => 'Permintaan penawaran :number sedang diproses tim kami.',
                    'closed' => 'Permintaan penawaran :number sudah selesai ditangani.',
                    'cancelled' => 'Permintaan penawaran :number dibatalkan.',
                ],
                'sample' => [
                    'approved' => 'Permintaan sampel :number disetujui. Kami akan menyiapkan dan mengirim sampelnya.',
                    'rejected' => 'Mohon maaf, permintaan sampel :number belum bisa kami penuhi.',
                    'shipped' => 'Sampel untuk permintaan :number sudah dikirim.',
                    'delivered' => 'Sampel untuk permintaan :number tercatat sudah diterima.',
                    'cancelled' => 'Permintaan sampel :number dibatalkan.',
                ],
            ],
            'payer' => [
                'ikn' => 'Ongkos kirim sampel ditanggung PT IKN.',
                'customer' => 'Ongkos kirim sampel ditanggung pemohon. Tim kami akan menghubungi Anda untuk pembayarannya.',
            ],
        ],
        'admin' => [
            'subject' => ':kind baru :number dari :company',
            'intro' => 'Ada :kind baru :number dari :company. Rinciannya di bawah ini.',
        ],
        'contact' => [
            'subject' => 'Pesan kontak baru dari :name',
            'intro' => ':name mengirim pesan lewat formulir kontak situs.',
        ],
        'label' => [
            'company' => 'Perusahaan',
            'pic' => 'PIC',
            'address' => 'Alamat perusahaan',
            'shipping_address' => 'Alamat kirim sampel',
            'remark' => 'Catatan',
            'note' => 'Catatan dari tim kami',
            'reason' => 'Alasan',
            'courier' => 'Kurir',
            'tracking_number' => 'Nomor resi',
            'shipped_at' => 'Tanggal kirim',
            'phone' => 'Telepon',
            'subject' => 'Subjek',
        ],
    ],

    'attributes' => [
        'companyName' => 'nama perusahaan',
        'businessType' => 'jenis usaha',
        'businessTypeOther' => 'jenis usaha lainnya',
        'companyAddress.countryCode' => 'negara',
        'companyAddress.provinceCode' => 'provinsi',
        'companyAddress.regencyCode' => 'kabupaten/kota',
        'companyAddress.province' => 'provinsi/negara bagian',
        'companyAddress.city' => 'kota',
        'companyAddress.addressLine' => 'alamat',
        'companyAddress.lat' => 'titik peta',
        'companyAddress.lng' => 'titik peta',
        'shippingAddress.countryCode' => 'negara',
        'shippingAddress.provinceCode' => 'provinsi',
        'shippingAddress.regencyCode' => 'kabupaten/kota',
        'shippingAddress.province' => 'provinsi/negara bagian',
        'shippingAddress.city' => 'kota',
        'shippingAddress.addressLine' => 'alamat',
        'shippingAddress.postalCode' => 'kode pos',
        'shippingAddress.lat' => 'titik peta',
        'shippingAddress.lng' => 'titik peta',
        'picName' => 'nama PIC',
        'picPhone' => 'nomor HP/WhatsApp PIC',
        'picEmail' => 'email PIC',
        'remark' => 'catatan',
        'items' => 'produk',
        'items.*.productId' => 'produk',
        'items.*.quantity' => 'jumlah',
        'items.*.specNote' => 'catatan spesifikasi',
        'attachment' => 'lampiran',
        'shippingPayer' => 'penanggung ongkir',
        'note' => 'catatan',
        'courier' => 'kurir',
        'trackingNumber' => 'nomor resi',
        'shippedAt' => 'tanggal kirim',
        'number' => 'nomor permintaan',
        'email' => 'email',
    ],
];
