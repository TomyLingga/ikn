<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Nomor PO/kontrak pembeli (ASUMSI A-113): diisi customer saat checkout (opsional), boleh diubah admin; dicetak di invoice
// ("Sesuai SP No." / "Sesuai Kontrak No." / "Purchase Order"). Rincian palet & batch disimpan di orders.shipment_details.
class AddPurchaseOrderToOrdersTable extends Migration
{
    public function up()
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->string('po_number', 64)->nullable()->after('note');
            $table->date('po_date')->nullable()->after('po_number');
        });
    }

    public function down()
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn(['po_number', 'po_date']);
        });
    }
}
