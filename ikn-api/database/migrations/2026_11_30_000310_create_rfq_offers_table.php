<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Penawaran harga dari permintaan penawaran (RFQ) per putaran (ASUMSI A-106): admin menawar per baris produk (qty +
// harga satuan), customer menerima, menolak, atau membalas dengan harga satuan per baris. Uang decimal(15,2) satuan
// mayor seperti kolom uang lain; API mengirim satuan terkecil. Hanya satu putaran terbuka (proposed/accepted) per RFQ
// (indeks unik parsial), dan satu order per penawaran yang diterima (orders.rfq_offer_id unik).
class CreateRfqOffersTable extends Migration
{
    public function up()
    {
        Schema::create('rfq_offers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('quote_request_id')->constrained('quote_requests')->cascadeOnDelete();
            $table->unsignedInteger('round');
            $table->string('proposed_by', 16); // admin | customer
            $table->string('currency', 3);
            $table->foreignId('category_id')->nullable()->constrained('categories')->nullOnDelete();
            $table->decimal('subtotal', 15, 2); // satuan mayor, salinan Σ qty × harga satuan untuk daftar
            $table->text('note')->nullable();
            $table->timestampTz('valid_until')->nullable(); // putaran customer: null sampai admin menerimanya
            $table->string('status', 16); // proposed | accepted | rejected | countered | superseded | expired | ordered
            $table->text('response_note')->nullable(); // alasan tolak customer
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('responded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('responded_at')->nullable();
            $table->timestampTz('accepted_at')->nullable();
            $table->timestampTz('ordered_at')->nullable();
            $table->timestampsTz();

            $table->unique(['quote_request_id', 'round']);
            $table->index(['status', 'valid_until']);
        });

        DB::statement("CREATE UNIQUE INDEX rfq_offers_one_open ON rfq_offers (quote_request_id) WHERE status IN ('proposed', 'accepted')");

        Schema::create('rfq_offer_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('rfq_offer_id')->constrained('rfq_offers')->cascadeOnDelete();
            $table->foreignId('product_id')->nullable()->constrained('products')->nullOnDelete();
            $table->jsonb('product_snapshot'); // { id, slug, code, name {id,en}, unit, categoryId }
            $table->unsignedBigInteger('qty');
            $table->decimal('unit_price', 15, 2); // satuan mayor mata uang penawaran
            $table->string('note', 500)->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestampsTz();

            $table->index('rfq_offer_id');
        });
    }

    public function down()
    {
        Schema::dropIfExists('rfq_offer_lines');
        Schema::dropIfExists('rfq_offers');
    }
}
