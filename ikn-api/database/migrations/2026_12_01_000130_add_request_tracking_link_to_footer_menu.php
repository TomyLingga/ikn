<?php

use Database\Seeders\MenuSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// Menu footer mendapat "Lacak Permintaan" (/permintaan) sesudah "Minta Sampel" (MenuSeeder::footerTrackItem), agar tamu
// punya tempat membuka halaman lacak. Navbar tidak diubah. Hanya bila footer masih memuat kedua tautan permintaan
// seeder (2026_11_30_000530) dan belum ada tautan /permintaan; jalan ulang tidak menambah apa pun.
class AddRequestTrackingLinkToFooterMenu extends Migration
{
    public function up(): void
    {
        $menuId = DB::table('menus')->where('location', 'footer')->value('id');
        if (! $menuId) {
            return;
        }
        $top = DB::table('menu_items')->where('menu_id', $menuId)->whereNull('parent_id')->orderBy('sort_order')->orderBy('id')->get(['id', 'key', 'url']);
        $item = MenuSeeder::footerTrackItem();
        $urls = $top->pluck('url')->all();
        // "already linked" looks at every footer item, also ones an admin moved under a parent
        $allUrls = DB::table('menu_items')->where('menu_id', $menuId)->pluck('url')->all();
        $requestUrls = array_column(MenuSeeder::footerRequestItems(), 'url');
        if (in_array($item['url'], $allUrls, true) || array_diff($requestUrls, $urls)) {
            return;
        }

        $ids = $top->pluck('id')->all();
        $lastUrl = $requestUrls[count($requestUrls) - 1];
        $last = $top->search(fn ($row) => $row->url === $lastUrl);
        $at = $last === false ? count($ids) : $last + 1;

        $now = now();
        $id = DB::table('menu_items')->insertGetId([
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
        $this->renumber(array_merge(array_slice($ids, 0, $at), [$id], array_slice($ids, $at)));
    }

    public function down(): void
    {
        $menuId = DB::table('menus')->where('location', 'footer')->value('id');
        if (! $menuId) {
            return;
        }
        DB::table('menu_items')->where('menu_id', $menuId)->whereNull('parent_id')->where('key', MenuSeeder::footerTrackItem()['key'])->delete();
        $this->renumber(DB::table('menu_items')->where('menu_id', $menuId)->whereNull('parent_id')->orderBy('sort_order')->orderBy('id')->pluck('id')->all());
    }

    private function renumber(array $ids): void
    {
        foreach (array_values($ids) as $position => $id) {
            DB::table('menu_items')->where('id', $id)->update(['sort_order' => $position]);
        }
    }
}
