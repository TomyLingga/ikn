<?php

// Rujukan media untuk pengecekan hapus (MediaService::isReferenced). Setiap area menambahkan
// barisnya sendiri; tabel yang belum ada (migrasi belum jalan) dilewati otomatis.
return [
    // [tabel, kolom foreign key ke media.id]
    'columns' => [
        ['posts', 'cover_media_id'],
        ['gallery_items', 'media_id'],
        ['certificates', 'media_id'],
        ['certificates', 'logo_media_id'],
        ['brochures', 'media_id'],
        ['customer_logos', 'media_id'],
        ['doc_links', 'media_id'],
        ['wbs_reports', 'attachment_media_id'],
        // Commerce
        ['categories', 'image_media_id'],
        // Kop/kaki invoice per kategori (ASUMSI A-113).
        ['categories', 'invoice_header_media_id'],
        ['categories', 'invoice_footer_media_id'],
        ['product_images', 'media_id'],
        ['payments', 'proof_media_id'],
        ['order_attachments', 'media_id'],
        ['chat_messages', 'attachment_media_id'],
        ['quote_requests', 'attachment_media_id'],
        // Lampiran perubahan status permintaan RFQ/sampel, mis. Delivery Order (ASUMSI A-112).
        ['request_status_history_attachments', 'media_id'],
    ],

    // [tabel, kolom jsonb, kunci] yang menyimpan id media di dalam JSON (mis. gambar QRIS metode bayar).
    'json_id_columns' => [
        ['payment_methods', 'config', 'qrisMediaId'],
        ['settings', 'value', 'mediaId'],
    ],

    // [tabel, kolom jsonb, kunci] berupa ARRAY objek yang memuat id media, mis. settings auth.slides [{mediaId}].
    'json_array_id_columns' => [
        ['settings', 'value', 'mediaId'],
    ],

    // [tabel, kolom jsonb/teks] yang mungkin memuat URL/path media (gambar inline editor, config).
    'text_columns' => [
        ['posts', 'body'],
        ['page_sections', 'content'],
        ['payment_methods', 'config'],
        ['settings', 'value'],
    ],
];
