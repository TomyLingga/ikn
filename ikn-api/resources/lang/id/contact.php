<?php

// Kategori pesan kontak (ASUMSI A-114).
return [
    'category_required' => 'Pilih kategori pesan.',
    'category_inactive' => 'Kategori ini sudah tidak tersedia. Pilih kategori lain.',
    'category_in_use' => 'Kategori ini masih punya :count pesan. Pindahkan pesannya ke kategori lain dulu.',
    'category_default_delete' => 'Kategori bawaan tidak bisa dihapus.',
    'category_default_inactive' => 'Kategori bawaan tidak bisa dinonaktifkan.',
    'category_move_same' => 'Pilih kategori tujuan yang berbeda.',
    'help_url_invalid' => 'Tautan harus berupa alamat halaman situs (diawali /) atau alamat http(s) lengkap.',
    'admin_invalid' => 'Akun ini bukan akun admin.',

    'attributes' => [
        'categoryId' => 'kategori',
        'name' => 'nama kategori',
        'name.id' => 'nama kategori (ID)',
        'name.en' => 'nama kategori (EN)',
        'emails' => 'email penerima',
        'emails.*' => 'email penerima',
        'adminIds' => 'akun admin',
        'adminIds.*' => 'akun admin',
        'helpText.id' => 'teks bantuan (ID)',
        'helpText.en' => 'teks bantuan (EN)',
        'helpUrl' => 'tautan bantuan',
        'helpLinkLabel.id' => 'label tautan (ID)',
        'helpLinkLabel.en' => 'label tautan (EN)',
        'sortOrder' => 'urutan',
        'isActive' => 'status aktif',
        'moveTo' => 'kategori tujuan',
    ],
];
