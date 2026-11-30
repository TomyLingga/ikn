<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Permintaan penawaran harga (RFQ, ASUMSI A-100): data perusahaan/PIC pemohon (tamu atau customer) + baris produk.
// Nomor RFQ-YYYYMM-NNNN; tracking_token = tautan pelacakan di email pemohon (tidak pernah dikirim ke admin).
class CreateQuoteRequestsTable extends Migration
{
    public function up()
    {
        Schema::create('quote_requests', function (Blueprint $table) {
            $table->id();
            $table->string('number', 20)->unique();
            $table->string('status', 24)->default('new')->index();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('locale', 5)->default('id');
            $table->string('company_name', 160);
            $table->string('business_type', 32);
            $table->string('business_type_other', 120)->nullable();
            $table->jsonb('company_address'); // {countryCode, provinceCode?, regencyCode?, province, city, addressLine, postalCode?, lat?, lng?}
            $table->string('pic_name', 120);
            $table->string('pic_phone', 40);
            $table->string('pic_email', 190)->index();
            $table->text('remark')->nullable();
            $table->foreignId('attachment_media_id')->nullable()->constrained('media')->nullOnDelete();
            $table->string('tracking_token', 64)->unique();
            $table->jsonb('source')->nullable(); // ip, userAgent, productSlug
            $table->timestampTz('status_changed_at')->nullable();
            $table->timestampsTz();
            $table->index(['user_id', 'created_at']);
        });

        Schema::create('quote_request_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('quote_request_id')->constrained('quote_requests')->cascadeOnDelete();
            $table->foreignId('product_id')->nullable()->constrained('products')->nullOnDelete();
            $table->string('product_slug', 160)->nullable();
            $table->jsonb('product_name'); // snapshot {id,en}
            $table->decimal('quantity', 15, 2);
            $table->string('unit', 20)->nullable();
            $table->text('spec_note')->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestampsTz();
        });
    }

    public function down()
    {
        Schema::dropIfExists('quote_request_items');
        Schema::dropIfExists('quote_requests');
    }
}
