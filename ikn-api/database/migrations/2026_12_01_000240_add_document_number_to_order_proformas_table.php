<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Nomor proforma dari pola kategori (ASUMSI A-113). Proforma memesan nomor urut di bingkai invoice ekspor
// (sequence_frame = pola invoice ekspor yang dirender untuk periode proforma, tanpa {urut}); invoice order itu memakai
// urutan dan periode yang sama. Baris lama tetap tanpa doc_number dan tampil "PI/{nomor order}".
class AddDocumentNumberToOrderProformasTable extends Migration
{
    public function up()
    {
        Schema::table('order_proformas', function (Blueprint $table) {
            $table->string('doc_number', 64)->nullable()->unique()->after('revision');
            $table->string('sequence_frame', 100)->nullable()->after('doc_number');
            $table->unsignedInteger('sequence')->nullable()->after('sequence_frame');
            $table->date('period_date')->nullable()->after('sequence');
            $table->unique(['sequence_frame', 'sequence']);
        });
    }

    public function down()
    {
        Schema::table('order_proformas', function (Blueprint $table) {
            $table->dropUnique(['sequence_frame', 'sequence']);
            $table->dropUnique(['doc_number']);
            $table->dropColumn(['doc_number', 'sequence_frame', 'sequence', 'period_date']);
        });
    }
}
