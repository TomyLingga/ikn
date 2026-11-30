<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Jenis lampiran order (ASUMSI A-103): general = lampiran biasa (A-74), signed_invoice = scan invoice bertanda tangan
// (paling banyak satu per order; unggah ulang menggantikan yang lama).
class AddKindToOrderAttachmentsTable extends Migration
{
    public function up()
    {
        Schema::table('order_attachments', function (Blueprint $table) {
            $table->string('kind', 20)->default('general')->after('media_id');
            $table->index(['order_id', 'kind']);
        });
    }

    public function down()
    {
        Schema::table('order_attachments', function (Blueprint $table) {
            $table->dropIndex(['order_id', 'kind']);
            $table->dropColumn('kind');
        });
    }
}
