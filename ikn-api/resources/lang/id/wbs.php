<?php

// Email kabar laporan WBS baru untuk admin (ASUMSI A-115). Tidak pernah memuat isi laporan.
return [
    'mail' => [
        'new' => [
            'subject' => 'Laporan WBS baru :code',
            'intro' => 'Ada laporan baru di Whistle Blowing System.',
            'privacy' => 'Isi laporan tidak dikirim lewat email. Buka halaman WBS di panel admin untuk membacanya.',
            'button' => 'Buka halaman WBS',
        ],
        'label' => [
            'code' => 'Kode laporan',
            'received_at' => 'Waktu masuk',
        ],
    ],
];
