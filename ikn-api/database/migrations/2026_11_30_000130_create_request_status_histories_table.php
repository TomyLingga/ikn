<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Riwayat status permintaan (RFQ dan sampel): satu baris per perubahan, from_status null = permintaan dibuat.
// requestable_type = alias model (quote_request|sample_request), bukan nama kelas.
class CreateRequestStatusHistoriesTable extends Migration
{
    public function up()
    {
        Schema::create('request_status_histories', function (Blueprint $table) {
            $table->id();
            $table->string('requestable_type', 40);
            $table->unsignedBigInteger('requestable_id');
            $table->string('from_status', 24)->nullable();
            $table->string('to_status', 24);
            $table->text('note')->nullable();
            $table->string('actor_type', 16); // admin|customer|guest|system
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('actor_name', 120)->nullable();
            $table->jsonb('meta')->nullable();
            $table->timestampTz('created_at');
            $table->index(['requestable_type', 'requestable_id', 'created_at'], 'request_status_histories_owner_index');
        });
    }

    public function down()
    {
        Schema::dropIfExists('request_status_histories');
    }
}
