<?php

use Database\Seeders\CmsPageSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// Kemitraan, section "permintaan-produk" (link_cards): kartu "Minta penawaran" menuju formulir /permintaan/penawaran
// (sebelumnya /kontak) dan kartu baru "Minta sampel" (/permintaan/sampel) disisipkan sesudahnya. Pola A-59:
// - kartu penawaran diubah hanya bila masih isi seeder lama (ikon tag, judul "Minta penawaran", URL /kontak);
// - kartu sampel disisipkan hanya bila susunan kartu masih sama dengan seeder (katalog, penawaran, brosur, live chat:
//   ikon + URL, urutan sama, tanpa kartu lain). Section yang sudah disunting admin (kartu ditambah, dihapus, diurutkan
//   ulang, atau tautannya diganti) dibiarkan apa adanya; kartu sampel bisa ditambahkan admin sendiri.
class AddRequestCardsToPartnershipPage extends Migration
{
    private const OLD_QUOTE_URL = '/kontak';

    private const OLD_QUOTE_TITLE = 'Minta penawaran';

    /** Susunan kartu seeder sebelum kartu sampel (ikon|URL, sesudah URL kartu penawaran diganti). */
    private const SEEDED_SHAPE = ['bag|/catalog', 'tag|/permintaan/penawaran', 'package|/bisnis#unduhan', 'chat|/kontak'];

    public function up(): void
    {
        $row = $this->section();
        if (! $row) {
            return;
        }
        [$quote, $sample] = $this->cards();
        $content = json_decode($row->content, true) ?: [];
        $items = array_values($content['items'] ?? []);

        foreach ($items as $i => $item) {
            if (($item['icon'] ?? null) === 'tag' && ($item['url'] ?? null) === self::OLD_QUOTE_URL
                && ($item['title']['id'] ?? null) === self::OLD_QUOTE_TITLE) {
                $items[$i]['url'] = $quote['url'];
            }
        }
        $shape = array_map(fn ($item) => ($item['icon'] ?? '').'|'.($item['url'] ?? ''), $items);
        // Hanya susunan seeder (4 kartu, tanpa kartu sampel); jalan ulang tidak menambah apa pun karena sudah 5 kartu.
        if ($shape === self::SEEDED_SHAPE) {
            array_splice($items, 2, 0, [$sample]);
        }

        $content['items'] = $items;
        $this->save($row->id, $content);
    }

    public function down(): void
    {
        $row = $this->section();
        if (! $row) {
            return;
        }
        [$quote, $sample] = $this->cards();
        $content = json_decode($row->content, true) ?: [];
        $items = [];
        foreach ($content['items'] ?? [] as $item) {
            if (($item['url'] ?? null) === $sample['url'] && ($item['title']['id'] ?? null) === $sample['title']['id']) {
                continue;
            }
            if (($item['url'] ?? null) === $quote['url'] && ($item['title']['id'] ?? null) === $quote['title']['id']) {
                $item['url'] = self::OLD_QUOTE_URL;
            }
            $items[] = $item;
        }
        $content['items'] = $items;
        $this->save($row->id, $content);
    }

    private function cards(): array
    {
        return CmsPageSeeder::requestCards(fn (string $id, string $en) => ['id' => $id, 'en' => $en]);
    }

    private function section(): ?object
    {
        $pageId = DB::table('pages')->where('slug', 'kemitraan')->value('id');
        if (! $pageId) {
            return null;
        }

        return DB::table('page_sections')->where('page_id', $pageId)->where('key', 'permintaan-produk')->where('type', 'link_cards')->first(['id', 'content']);
    }

    private function save(int $id, array $content): void
    {
        DB::table('page_sections')->where('id', $id)->update([
            'content' => json_encode($content, JSON_UNESCAPED_UNICODE),
            'updated_at' => now(),
        ]);
    }
}
