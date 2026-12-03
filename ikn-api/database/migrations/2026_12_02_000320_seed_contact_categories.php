<?php

use Database\Seeders\ContactCategorySeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// Migrasi data (pola ASUMSI A-59): delapan kategori pesan kontak bawaan dari ContactCategorySeeder::defaults() untuk
// DB baru maupun yang sudah terisi. Jalan ulang tidak menambah atau menimpa apa pun.
class SeedContactCategories extends Migration
{
    public function up()
    {
        ContactCategorySeeder::ensureDefaults();
    }

    public function down()
    {
        // contact_messages.category_id sudah dilepas oleh down() migrasi 000330, jadi baris bawaan aman dihapus.
        DB::table('contact_categories')->whereIn('slug', array_column(ContactCategorySeeder::defaults(), 'slug'))->delete();
    }
}
