<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Jumlah sampel ditentukan tim IKN saat menyetujui (ASUMSI A-112), bukan oleh pemohon. `quantity` lama (jumlah yang
// diminta pemohon) menjadi nullable: permintaan baru tidak mengisinya, baris lama tetap terbaca sebagai data lama.
class AddApprovedQuantityToSampleRequestItemsTable extends Migration
{
    public function up()
    {
        DB::statement('ALTER TABLE sample_request_items ALTER COLUMN quantity DROP NOT NULL');

        Schema::table('sample_request_items', function (Blueprint $table) {
            $table->decimal('approved_quantity', 15, 2)->nullable()->after('unit');
            $table->string('approved_unit', 20)->nullable()->after('approved_quantity');
        });
    }

    public function down()
    {
        // Kolom lama wajib terisi lagi: pakai jumlah yang disetujui bila ada, selain itu 0.
        DB::statement('UPDATE sample_request_items SET quantity = COALESCE(approved_quantity, 0) WHERE quantity IS NULL');
        DB::statement('ALTER TABLE sample_request_items ALTER COLUMN quantity SET NOT NULL');

        Schema::table('sample_request_items', function (Blueprint $table) {
            $table->dropColumn(['approved_quantity', 'approved_unit']);
        });
    }
}
