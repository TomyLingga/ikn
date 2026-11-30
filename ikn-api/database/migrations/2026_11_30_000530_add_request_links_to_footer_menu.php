<?php

use Database\Seeders\MenuSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// Menu footer mendapat "Minta Penawaran" (/permintaan/penawaran) dan "Minta Sampel" (/permintaan/sampel) sesudah
// Kemitraan (MenuSeeder::footerRequestItems). Navbar tidak diubah. Item yang URL-nya sudah ada di footer dilewati.
class AddRequestLinksToFooterMenu extends Migration
{
    public function up(): void
    {
        $menuId = DB::table('menus')->where('location', 'footer')->value('id');
        if (! $menuId) {
            return;
        }
        $top = DB::table('menu_items')->where('menu_id', $menuId)->whereNull('parent_id')->orderBy('sort_order')->orderBy('id')->get(['id', 'key', 'url']);
        $existing = $top->pluck('url')->all();
        $new = array_values(array_filter(MenuSeeder::footerRequestItems(), fn ($item) => ! in_array($item['url'], $existing, true)));
        if (! $new) {
            return;
        }

        // Sisipkan sesudah Kemitraan; tanpa Kemitraan = sebelum Kontak, atau di akhir.
        $ids = $top->pluck('id')->all();
        $after = $top->search(fn ($row) => $row->key === 'kemitraan' || $row->url === '/kemitraan');
        if ($after === false) {
            $contact = $top->search(fn ($row) => $row->key === 'kontak' || $row->url === '/kontak');
            $at = $contact === false ? count($ids) : $contact;
        } else {
            $at = $after + 1;
        }

        $now = now();
        $order = array_slice($ids, 0, $at);
        foreach ($new as $item) {
            $order[] = DB::table('menu_items')->insertGetId([
                'menu_id' => $menuId,
                'parent_id' => null,
                'key' => $item['key'],
                'label' => json_encode($item['label'], JSON_UNESCAPED_UNICODE),
                'description' => null,
                'url' => $item['url'],
                'sort_order' => 0,
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
        $order = array_merge($order, array_slice($ids, $at));
        foreach ($order as $position => $id) {
            DB::table('menu_items')->where('id', $id)->update(['sort_order' => $position]);
        }
    }

    public function down(): void
    {
        $menuId = DB::table('menus')->where('location', 'footer')->value('id');
        if (! $menuId) {
            return;
        }
        $keys = array_column(MenuSeeder::footerRequestItems(), 'key');
        DB::table('menu_items')->where('menu_id', $menuId)->whereNull('parent_id')->whereIn('key', $keys)->delete();
        $ids = DB::table('menu_items')->where('menu_id', $menuId)->whereNull('parent_id')->orderBy('sort_order')->orderBy('id')->pluck('id');
        foreach ($ids as $position => $id) {
            DB::table('menu_items')->where('id', $id)->update(['sort_order' => $position]);
        }
    }
}
