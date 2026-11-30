<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Permintaan sampel (ASUMSI A-101): data pemohon sama dengan RFQ + alamat kirim sampel. Tim IKN menyetujui atau
// menolak; saat menyetujui, penanggung ongkir (ikn|customer) dicatat. Ongkir yang ditanggung pemohon dibayar di luar
// aplikasi; aplikasi hanya mencatat penanggung, status, kurir, dan resi.
class CreateSampleRequestsTable extends Migration
{
    public function up()
    {
        Schema::create('sample_requests', function (Blueprint $table) {
            $table->id();
            $table->string('number', 20)->unique();
            $table->string('status', 24)->default('new')->index();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('locale', 5)->default('id');
            $table->string('company_name', 160);
            $table->string('business_type', 32);
            $table->string('business_type_other', 120)->nullable();
            $table->jsonb('company_address');
            $table->string('pic_name', 120);
            $table->string('pic_phone', 40);
            $table->string('pic_email', 190)->index();
            $table->text('remark')->nullable();
            $table->boolean('shipping_same_as_company')->default(false);
            $table->jsonb('shipping_address'); // bentuk sama dengan company_address, lat/lng wajib
            $table->string('shipping_payer', 16)->nullable(); // ikn|customer, diisi saat disetujui
            $table->text('decision_note')->nullable(); // catatan persetujuan atau alasan penolakan
            $table->string('courier', 80)->nullable();
            $table->string('tracking_number', 80)->nullable();
            $table->timestampTz('shipped_at')->nullable();
            $table->timestampTz('delivered_at')->nullable();
            $table->string('tracking_token', 64)->unique();
            $table->jsonb('source')->nullable();
            $table->timestampTz('status_changed_at')->nullable();
            $table->timestampsTz();
            $table->index(['user_id', 'created_at']);
        });

        Schema::create('sample_request_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sample_request_id')->constrained('sample_requests')->cascadeOnDelete();
            $table->foreignId('product_id')->nullable()->constrained('products')->nullOnDelete();
            $table->string('product_slug', 160)->nullable();
            $table->jsonb('product_name');
            $table->decimal('quantity', 15, 2);
            $table->string('unit', 20)->nullable();
            $table->text('spec_note')->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestampsTz();
        });
    }

    public function down()
    {
        Schema::dropIfExists('sample_request_items');
        Schema::dropIfExists('sample_requests');
    }
}
