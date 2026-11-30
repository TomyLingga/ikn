<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Order dari penawaran harga RFQ (ASUMSI A-106): rujukan putaran yang diterima (unik = satu order per penawaran) +
// snapshot {offerId, round, rfqNumber, currency, lines}. order_items.stock_tracked = false untuk baris yang tidak
// memakai stok (produk made_to_order atau harga "Penawaran"); OrderStateMachine melewati release/commit baris itu.
class AddRfqOfferToOrdersTable extends Migration
{
    public function up()
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->foreignId('rfq_offer_id')->nullable()->unique()->constrained('rfq_offers')->nullOnDelete();
            $table->jsonb('rfq_offer_snapshot')->nullable();
        });

        Schema::table('order_items', function (Blueprint $table) {
            $table->boolean('stock_tracked')->default(true);
        });
    }

    public function down()
    {
        Schema::table('order_items', function (Blueprint $table) {
            $table->dropColumn('stock_tracked');
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->dropConstrainedForeignId('rfq_offer_id');
            $table->dropColumn('rfq_offer_snapshot');
        });
    }
}
