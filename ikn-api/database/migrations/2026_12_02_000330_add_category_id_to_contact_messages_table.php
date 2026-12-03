<?php

use Database\Seeders\ContactCategorySeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Pesan kontak kini selalu punya kategori (ASUMSI A-114). Pesan lama: type "quote" masuk kategori penawaran harga,
// sisanya ke kategori bawaan "Lainnya". Kategori yang masih punya pesan tidak bisa dihapus (restrict).
class AddCategoryIdToContactMessagesTable extends Migration
{
    public function up()
    {
        Schema::table('contact_messages', function (Blueprint $table) {
            $table->foreignId('category_id')->nullable()->constrained('contact_categories')->restrictOnDelete();
            $table->index(['category_id', 'status']);
        });

        $default = DB::table('contact_categories')->where('is_default', true)->value('id');
        $quote = DB::table('contact_categories')->where('slug', ContactCategorySeeder::SLUG_QUOTE)->value('id') ?: $default;
        if ($default) {
            DB::table('contact_messages')->whereNull('category_id')->where('type', 'quote')->update(['category_id' => $quote]);
            DB::table('contact_messages')->whereNull('category_id')->update(['category_id' => $default]);
        }
    }

    public function down()
    {
        Schema::table('contact_messages', function (Blueprint $table) {
            $table->dropIndex(['category_id', 'status']);
            $table->dropConstrainedForeignId('category_id');
        });
    }
}
