<?php

use Database\Seeders\CmsPageSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// Kemitraan, section "permintaan-produk" (link_cards): kartu "Lacak permintaan" (/permintaan) disisipkan sesudah kartu
// sampel (CmsPageSeeder::requestTrackCard). Pola A-59 seperti 2026_11_30_000520: hanya bila susunan kartu masih sama
// dengan seeder (katalog, penawaran, sampel, brosur, live chat: ikon + URL, urutan sama, tanpa kartu lain). Section yang
// sudah disunting admin dibiarkan; jalan ulang tidak menambah apa pun karena susunannya sudah berubah.
class AddRequestTrackingCardToPartnershipPage extends Migration
{
    /** Susunan kartu seeder sesudah 2026_11_30_000520 (ikon|URL). */
    private const SEEDED_SHAPE = ['bag|/catalog', 'tag|/permintaan/penawaran', 'flask|/permintaan/sampel', 'package|/bisnis#unduhan', 'chat|/kontak'];

    public function up(): void
    {
        $row = $this->section();
        if (! $row) {
            return;
        }
        $content = json_decode($row->content, true) ?: [];
        $items = array_values($content['items'] ?? []);
        $shape = array_map(fn ($item) => ($item['icon'] ?? '').'|'.($item['url'] ?? ''), $items);
        if ($shape !== self::SEEDED_SHAPE) {
            return;
        }

        array_splice($items, 3, 0, [$this->card()]);
        $content['items'] = $items;
        $this->save($row->id, $content);
    }

    public function down(): void
    {
        $row = $this->section();
        if (! $row) {
            return;
        }
        $card = $this->card();
        $content = json_decode($row->content, true) ?: [];
        $content['items'] = array_values(array_filter(
            $content['items'] ?? [],
            fn ($item) => ! (($item['url'] ?? null) === $card['url'] && ($item['title']['id'] ?? null) === $card['title']['id'])
        ));
        $this->save($row->id, $content);
    }

    private function card(): array
    {
        return CmsPageSeeder::requestTrackCard(fn (string $id, string $en) => ['id' => $id, 'en' => $en]);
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
