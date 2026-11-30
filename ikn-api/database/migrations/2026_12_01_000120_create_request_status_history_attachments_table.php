<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Lampiran pada satu perubahan status permintaan RFQ/sampel (ASUMSI A-112), mis. Delivery Order, packing list, AWB
// saat sampel dikirim. Berkas di disk private; media tidak bisa dihapus selama dirujuk (config/media_references.php).
class CreateRequestStatusHistoryAttachmentsTable extends Migration
{
    public function up()
    {
        Schema::create('request_status_history_attachments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('request_status_history_id')->constrained('request_status_histories')->cascadeOnDelete();
            $table->foreignId('media_id')->constrained('media');
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestampTz('created_at')->nullable();
            $table->unique(['request_status_history_id', 'media_id'], 'request_status_history_attachments_unique');
            $table->index('media_id');
        });
    }

    public function down()
    {
        Schema::dropIfExists('request_status_history_attachments');
    }
}
