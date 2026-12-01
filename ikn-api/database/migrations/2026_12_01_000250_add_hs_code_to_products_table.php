<?php

use Database\Seeders\CatalogSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// HS code produk (ASUMSI A-113), opsional, dicetak di dokumen ekspor ("H.S. 39139090"). Basis data yang sudah ada mendapat
// HS code Resiprene 35 dari invoice ekspor klien bila masih kosong. down(): kolom dibuang.
class AddHsCodeToProductsTable extends Migration
{
    public function up()
    {
        Schema::table('products', function (Blueprint $table) {
            $table->string('hs_code', 20)->nullable()->after('code');
        });

        foreach (CatalogSeeder::HS_CODES as $slug => $code) {
            DB::table('products')->where('slug', $slug)->whereNull('hs_code')->update(['hs_code' => $code]);
        }
    }

    public function down()
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn('hs_code');
        });
    }
}
