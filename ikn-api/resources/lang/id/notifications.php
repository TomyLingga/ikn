<?php

// Teks notifikasi dalam aplikasi (lonceng portal customer dan panel admin) dan pesan area notifikasi/chat.
return [
    'order' => [
        'placed' => [
            'title' => 'Pesanan dibuat',
            'body' => 'Pesanan :number menunggu pembayaran. Selesaikan sebelum batas waktu.',
        ],
        'payment_accepted' => [
            'title' => 'Pembayaran diterima',
            'body' => 'Pembayaran pesanan :number sudah diverifikasi. Pesanan segera kami proses.',
        ],
        'payment_rejected' => [
            'title' => 'Bukti pembayaran ditolak',
            'body' => 'Bukti pembayaran pesanan :number ditolak: :reason. Unggah ulang bukti yang benar.',
        ],
        'payment_reminder' => [
            'title' => 'Segera selesaikan pembayaran',
            'body' => 'Batas waktu pembayaran pesanan :number hampir habis.',
        ],
        'expired' => [
            'title' => 'Pesanan kedaluwarsa',
            'body' => 'Pesanan :number dibatalkan otomatis karena melewati batas waktu pembayaran.',
        ],
        'cancelled' => [
            'title' => 'Pesanan dibatalkan',
            'body' => 'Pesanan :number dibatalkan.',
        ],
        'processing' => [
            'title' => 'Pesanan diproses',
            'body' => 'Pesanan :number sedang kami siapkan.',
        ],
        'shipped' => [
            'title' => 'Pesanan dikirim',
            'body' => 'Pesanan :number dikirim via :courier, resi :tracking.',
        ],
        'ready_for_pickup' => [
            'title' => 'Pesanan siap diambil',
            'body' => 'Pesanan :number siap diambil di :label.',
        ],
        'shipped_on_board' => [
            'title' => 'Pesanan dimuat ke kapal',
            'body' => 'Pesanan :number dimuat ke kapal :vessel, B/L :bl.',
        ],
        'proforma_updated' => [
            'title' => 'Proforma invoice diperbarui',
            'body' => 'Proforma invoice :label untuk pesanan :number tersedia di halaman pesanan.',
        ],
        'picked_up' => [
            'title' => 'Pesanan sudah diambil',
            'body' => 'Pesanan :number tercatat sudah diambil. Konfirmasi selesai bila barang sesuai.',
        ],
        'attachment' => [
            'title' => 'Dokumen pesanan baru',
            'body' => 'Kami melampirkan ":label" pada pesanan :number.',
        ],
        'signed_invoice' => [
            'title' => 'Invoice bertanda tangan tersedia',
            'body' => 'Scan invoice :invoice bertanda tangan untuk pesanan :number bisa diunduh di halaman pesanan.',
        ],
        'tracking' => [
            'title' => 'Kabar pengiriman',
            'body' => 'Pesanan :number: :note',
        ],
        'delivered' => [
            'title' => 'Pesanan diterima',
            'body' => 'Pesanan :number sudah sampai. Konfirmasi selesai bila barang sesuai.',
        ],
        // Termin (ASUMSI A-97): pesanan tidak bisa diselesaikan selama ada termin belum lunas.
        'delivered_balance_due' => [
            'title' => 'Pesanan diterima',
            'body' => 'Pesanan :number sudah sampai. Pesanan diselesaikan setelah sisa tagihan :outstanding lunas.',
        ],
        'picked_up_balance_due' => [
            'title' => 'Pesanan sudah diambil',
            'body' => 'Pesanan :number tercatat sudah diambil. Pesanan diselesaikan setelah sisa tagihan :outstanding lunas.',
        ],
        'completed' => [
            'title' => 'Pesanan selesai',
            'body' => 'Pesanan :number selesai. Bagikan pengalaman Anda lewat ulasan.',
        ],
        // Penawaran ongkir CIF (ASUMSI A-89).
        'freight_requested' => [
            'title' => 'Pesanan diterima, menunggu ongkir',
            'body' => 'Pesanan :number ke :port menunggu penawaran ongkir dari tim kami.',
        ],
        'freight_quoted' => [
            'title' => 'Penawaran ongkir tersedia',
            'body' => 'Penawaran ongkir :total untuk pesanan :number berlaku sampai :until. Setujui atau ajukan harga balasan.',
        ],
        'freight_quote_extended' => [
            'title' => 'Masa berlaku penawaran diperpanjang',
            'body' => 'Penawaran ongkir :total untuk pesanan :number kini berlaku sampai :until.',
        ],
        'freight_accepted' => [
            'title' => 'Ongkir disepakati',
            'body' => 'Ongkir :total untuk pesanan :number disepakati. Selesaikan pembayaran sebelum batas waktu.',
        ],
        'freight_expired' => [
            'title' => 'Penawaran ongkir kedaluwarsa',
            'body' => 'Penawaran ongkir putaran :round untuk pesanan :number melewati masa berlaku. Tim kami akan memperbaruinya.',
        ],
        'freight_cancelled' => [
            'title' => 'Pesanan dibatalkan',
            'body' => 'Pesanan :number dibatalkan otomatis karena melewati batas tunggu penawaran ongkir.',
        ],
        // Termin pembayaran (ASUMSI A-97).
        'installment_due' => [
            'title' => 'Tagihan termin',
            'body' => ':label sebesar :amount untuk pesanan :number sudah bisa dibayar. Jatuh tempo :due.',
        ],
        'installment_due_changed' => [
            'title' => 'Jatuh tempo termin diubah',
            'body' => 'Jatuh tempo :label pesanan :number kini :due.',
        ],
        'installment_reminder' => [
            'title' => 'Pengingat pembayaran termin',
            'body' => ':label sebesar :amount untuk pesanan :number jatuh tempo :due.',
        ],
        'installment_overdue' => [
            'title' => 'Termin melewati jatuh tempo',
            'body' => ':label sebesar :amount untuk pesanan :number melewati jatuh tempo :due. Mohon segera dibayar.',
        ],
        'installment_paid' => [
            'title' => 'Pembayaran termin diterima',
            'body' => 'Pembayaran :label pesanan :number sudah diverifikasi. Sisa tagihan :outstanding.',
        ],
        'installment_rejected' => [
            'title' => 'Bukti pembayaran ditolak',
            'body' => 'Bukti pembayaran :label pesanan :number ditolak: :reason. Unggah ulang bukti yang benar.',
        ],
        'fully_paid' => [
            'title' => 'Pesanan lunas',
            'body' => 'Pembayaran :label pesanan :number sudah diverifikasi. Seluruh tagihan sudah lunas.',
        ],
    ],
    'account' => [
        'approved' => [
            'title' => 'Akun disetujui',
            'body' => 'Akun Anda sudah aktif. Sekarang Anda bisa membuat pesanan.',
        ],
        'rejected' => [
            'title' => 'Pendaftaran ditolak',
            'body' => 'Pendaftaran akun Anda ditolak: :reason',
        ],
    ],
    'voucher' => [
        'assigned' => [
            'title' => 'Voucher baru untuk Anda',
            'body' => 'Gunakan kode :code saat checkout.',
        ],
    ],
    // Lonceng panel admin: penerima = admin aktif yang punya modulnya (InAppNotifier::admins).
    'admin' => [
        'order_placed' => [
            'title' => 'Pesanan baru',
            'body' => ':customer membuat pesanan :number senilai :total.',
        ],
        'freight_requested' => [
            'title' => 'Pesanan baru, perlu penawaran ongkir',
            'body' => 'Pesanan :number dari :customer ke :port menunggu penawaran ongkir.',
        ],
        'payment_proof' => [
            'title' => 'Bukti bayar masuk',
            'body' => ':customer mengunggah bukti bayar pesanan :number. Periksa lalu verifikasi.',
        ],
        'payment_proof_installment' => [
            'title' => 'Bukti bayar termin masuk',
            'body' => ':customer mengunggah bukti bayar :label pesanan :number. Periksa lalu verifikasi.',
        ],
        'freight_countered' => [
            'title' => 'Harga balasan ongkir',
            'body' => ':customer mengajukan ongkir :total untuk pesanan :number.',
        ],
        'freight_accepted' => [
            'title' => 'Penawaran ongkir disetujui',
            'body' => ':customer menyetujui ongkir :total untuk pesanan :number. Pesanan menunggu pembayaran.',
        ],
        'freight_expired' => [
            'title' => 'Penawaran ongkir kedaluwarsa',
            'body' => 'Penawaran ongkir putaran :round untuk pesanan :number belum dijawab :customer. Perpanjang atau kirim penawaran baru.',
        ],
        'order_cancelled' => [
            'title' => 'Pesanan dibatalkan customer',
            'body' => ':customer membatalkan pesanan :number.',
        ],
        'order_received' => [
            'title' => 'Pesanan diterima customer',
            'body' => ':customer mengonfirmasi pesanan :number sudah diterima.',
        ],
        'order_completed' => [
            'title' => 'Pesanan diselesaikan customer',
            'body' => ':customer menyelesaikan pesanan :number.',
        ],
        'customer_registered' => [
            'title' => 'Pendaftaran customer baru',
            'body' => ':who mendaftar dan menunggu persetujuan.',
        ],
        // Permintaan penawaran, sampel, dan pesan kontak (ASUMSI A-100, A-101).
        'quote_request_new' => [
            'title' => 'Permintaan penawaran baru',
            'body' => ':company mengirim permintaan penawaran :number.',
        ],
        'sample_request_new' => [
            'title' => 'Permintaan sampel baru',
            'body' => ':company mengirim permintaan sampel :number.',
        ],
        'contact_message_new' => [
            'title' => 'Pesan kontak baru',
            'body' => ':name mengirim pesan: :subject',
        ],
        // Kategori pesan kontak dan laporan WBS (ASUMSI A-114, A-115). Lonceng WBS tidak memuat isi laporan.
        'contact_message_moved' => [
            'title' => 'Pesan kontak dipindahkan',
            'body' => 'Pesan dari :name dipindahkan ke kategori :category.',
        ],
        'wbs_report_new' => [
            'title' => 'Laporan WBS baru',
            'body' => 'Laporan :code masuk pada :time.',
        ],
        // Penawaran harga RFQ (ASUMSI A-106).
        'rfq_offer_accepted' => [
            'title' => 'Penawaran harga disetujui',
            'body' => ':company menyetujui penawaran :number. Menunggu checkout.',
        ],
        'rfq_offer_rejected' => [
            'title' => 'Penawaran harga ditolak',
            'body' => ':company menolak penawaran :number: :reason',
        ],
        'rfq_offer_countered' => [
            'title' => 'Harga balasan penawaran',
            'body' => ':company mengajukan harga balasan :total untuk :number.',
        ],
        'rfq_offer_expired' => [
            'title' => 'Penawaran harga kedaluwarsa',
            'body' => 'Penawaran putaran :round untuk :number lewat masa berlaku. Perpanjang atau kirim penawaran baru.',
        ],
    ],

    // Permintaan penawaran/sampel milik customer (ASUMSI A-100).
    'request' => [
        'status_changed' => [
            'title' => 'Status permintaan :number',
            'body' => 'Permintaan :number sekarang berstatus :status.',
        ],
        // Penawaran harga RFQ (ASUMSI A-106).
        'offer_sent' => [
            'title' => 'Penawaran harga :number',
            'body' => 'Penawaran harga :total untuk :number berlaku sampai :until. Setujui, tolak, atau ajukan harga balasan.',
        ],
        'offer_revised' => [
            'title' => 'Penawaran harga baru :number',
            'body' => 'Penawaran baru :total untuk :number berlaku sampai :until.',
        ],
        'offer_extended' => [
            'title' => 'Penawaran :number diperpanjang',
            'body' => 'Penawaran untuk :number kini berlaku sampai :until.',
        ],
        'offer_counter_accepted' => [
            'title' => 'Harga balasan disetujui',
            'body' => 'Harga balasan Anda untuk :number disetujui. Checkout sebelum :until.',
        ],
        'offer_expired' => [
            'title' => 'Penawaran :number kedaluwarsa',
            'body' => 'Penawaran untuk :number lewat masa berlaku. Hubungi kami bila masih dibutuhkan.',
        ],
    ],

    'tracking_not_allowed' => 'Catatan perjalanan hanya bisa diubah saat order berstatus dikirim.',
    'chat_attachment_preview' => 'Lampiran: :name',
    'chat_context_invalid' => 'Produk atau pesanan yang dirujuk tidak ditemukan.',
    'chat_customer_invalid' => 'Customer tidak ditemukan.',
    'chat_attachment_rate_limited' => 'Terlalu banyak berkas dikirim dalam waktu singkat. Coba lagi dalam :seconds detik.',
    'chat_attachment_quota' => 'Batas lampiran percakapan ini untuk 24 jam sudah tercapai (:count berkas atau :mb MB). Kirim pesan teks, atau masuk ke akun untuk mengirim berkas lagi.',
    'chat_edit_window_passed' => 'Pesan hanya bisa diedit atau ditarik dalam :seconds detik setelah dikirim. Batas waktunya sudah lewat.',
    'chat_message_retracted' => 'Pesan ini sudah ditarik.',
    'chat_message_not_yours' => 'Anda hanya bisa mengedit atau menarik pesan yang Anda kirim sendiri.',

    'attributes' => [
        'note' => 'catatan',
        'body' => 'pesan',
        'customerId' => 'customer',
    ],
];
