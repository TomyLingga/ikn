<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Prefix nomor invoice per kategori produk (ASUMSI A-102). Kosong = setting commerce `invoice_prefix`.
class AddInvoicePrefixToCategoriesTable extends Migration
{
    public function up()
    {
        Schema::table('categories', function (Blueprint $table) {
            $table->string('invoice_prefix', 40)->nullable()->after('sort_order');
        });
    }

    public function down()
    {
        Schema::table('categories', function (Blueprint $table) {
            $table->dropColumn('invoice_prefix');
        });
    }
}
