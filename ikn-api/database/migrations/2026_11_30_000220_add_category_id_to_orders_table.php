<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Satu kategori produk per order (ASUMSI A-102): kategori disimpan saat checkout agar penomoran invoice tidak
// bergantung pada perubahan produk sesudahnya. Order lama diisi dari produk itemnya bila semua item satu kategori;
// order campuran lama tetap null (invoice-nya memakai prefix umum).
class AddCategoryIdToOrdersTable extends Migration
{
    public function up()
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->foreignId('category_id')->nullable()->after('user_id')->constrained('categories')->nullOnDelete();
        });

        DB::statement(<<<'SQL'
            UPDATE orders o SET category_id = c.category_id
            FROM (
                SELECT oi.order_id, MIN(p.category_id) AS category_id
                FROM order_items oi JOIN products p ON p.id = oi.product_id
                GROUP BY oi.order_id
                HAVING COUNT(DISTINCT p.category_id) = 1
            ) c
            WHERE c.order_id = o.id AND o.category_id IS NULL
        SQL);
    }

    public function down()
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropConstrainedForeignId('category_id');
        });
    }
}
