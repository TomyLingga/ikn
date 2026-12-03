<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Kategori pesan kontak yang dikelola admin (ASUMSI A-114): nama dua bahasa, daftar email penerima, teks bantuan +
// tautan di bawah dropdown formulir publik, dan akun admin yang boleh membuka (pivot kosong = semua admin modul messages).
class CreateContactCategoriesTable extends Migration
{
    public function up()
    {
        Schema::create('contact_categories', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 80)->unique();
            $table->jsonb('name');
            $table->jsonb('help_text')->nullable();
            $table->string('help_url', 300)->nullable();
            $table->jsonb('help_link_label')->nullable();
            $table->jsonb('emails')->default('[]');
            $table->boolean('is_active')->default(true);
            $table->boolean('is_default')->default(false);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestampsTz();
        });

        Schema::create('contact_category_admins', function (Blueprint $table) {
            $table->foreignId('contact_category_id')->constrained('contact_categories')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->primary(['contact_category_id', 'user_id']);
        });
    }

    public function down()
    {
        Schema::dropIfExists('contact_category_admins');
        Schema::dropIfExists('contact_categories');
    }
}
