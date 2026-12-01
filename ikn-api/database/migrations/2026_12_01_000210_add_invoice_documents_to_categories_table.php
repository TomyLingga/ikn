<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Dokumen invoice per kategori (ASUMSI A-113): tiga pola nomor (invoice lokal, invoice ekspor, proforma ekspor), format
// invoice lokal (sp = Surat Pesanan barang karet, contract = kontrak Resiprene), penanda tangan, kop/kaki gambar yang
// menggantikan pengaturan situs (A-83), dan pilihan menampilkan kaki halaman. Kolom invoice_prefix (A-102) dibiarkan
// sebagai sumber migrasi data 000220 dan tidak dipakai lagi oleh aplikasi; dibuang pada pembersihan berikutnya.
class AddInvoiceDocumentsToCategoriesTable extends Migration
{
    public function up()
    {
        Schema::table('categories', function (Blueprint $table) {
            $table->string('invoice_number_local', 100)->nullable()->after('invoice_prefix');
            $table->string('invoice_number_export', 100)->nullable()->after('invoice_number_local');
            $table->string('proforma_number_export', 100)->nullable()->after('invoice_number_export');
            $table->string('invoice_style', 16)->default('sp')->after('proforma_number_export');
            $table->string('invoice_signer_name', 120)->nullable()->after('invoice_style');
            $table->string('invoice_signer_title', 120)->nullable()->after('invoice_signer_name');
            $table->foreignId('invoice_header_media_id')->nullable()->after('invoice_signer_title')->constrained('media')->nullOnDelete();
            $table->foreignId('invoice_footer_media_id')->nullable()->after('invoice_header_media_id')->constrained('media')->nullOnDelete();
            $table->boolean('invoice_show_footer')->default(true)->after('invoice_footer_media_id');
        });
    }

    public function down()
    {
        Schema::table('categories', function (Blueprint $table) {
            $table->dropForeign(['invoice_header_media_id']);
            $table->dropForeign(['invoice_footer_media_id']);
            $table->dropColumn([
                'invoice_number_local', 'invoice_number_export', 'proforma_number_export', 'invoice_style',
                'invoice_signer_name', 'invoice_signer_title', 'invoice_header_media_id', 'invoice_footer_media_id', 'invoice_show_footer',
            ]);
        });
    }
}
