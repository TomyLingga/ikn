<?php

namespace Tests\Feature\Cms;

use App\Models\Page;
use App\Models\PageSection;
use Database\Seeders\CmsPageSeeder;
use Database\Seeders\MediaSeeder;
use Database\Seeders\MenuSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

// Review 2026-11-30: migrasi data 2026_11_30_000510 dan 000520 tidak boleh menimpa suntingan admin.
class RequestEntryMigrationGuardsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        $this->seed(MediaSeeder::class);
        $this->seed(MenuSeeder::class);
        $this->seed(CmsPageSeeder::class);
        // Keadaan sebelum kartu "Lacak permintaan" (2026_12_01_000140), yang diuji di RequestTrackingEntryTest.
        (new \AddRequestTrackingCardToPartnershipPage())->down();
    }

    private function section(string $slug, string $key): PageSection
    {
        return Page::where('slug', $slug)->firstOrFail()->sections()->where('key', $key)->firstOrFail();
    }

    private function setItems(PageSection $section, array $items): void
    {
        $content = $section->fresh()->content;
        $content['items'] = array_values($items);
        $section->update(['content' => $content]);
    }

    private function urls(PageSection $section): array
    {
        return array_column($section->fresh()->content['items'], 'url');
    }

    public function test_sample_card_is_only_added_to_the_seeded_card_layout(): void
    {
        $section = $this->section('kemitraan', 'permintaan-produk');
        $migration = new \AddRequestCardsToPartnershipPage();
        $migration->down();
        $seededOld = $section->fresh()->content['items'];
        $this->assertSame(['/catalog', '/kontak', '/bisnis#unduhan', '/kontak'], $this->urls($section));

        // Admin menghapus kartu brosur (3 kartu): kartu penawaran seeder tetap diarahkan ke formulir, kartu sampel tidak ditambah.
        $this->setItems($section, [$seededOld[0], $seededOld[1], $seededOld[3]]);
        $migration->up();
        $this->assertSame(['/catalog', '/permintaan/penawaran', '/kontak'], $this->urls($section));

        // Admin menambah kartu sendiri (5 kartu, < 8): tidak ada kartu sampel yang disisipkan.
        $own = ['icon' => 'star', 'title' => ['id' => 'Kartu admin', 'en' => 'Admin card'], 'body' => ['id' => '', 'en' => ''], 'url' => '/berita', 'link_label' => ['id' => '', 'en' => '']];
        $this->setItems($section, array_merge($seededOld, [$own]));
        $migration->up();
        $this->assertSame(['/catalog', '/permintaan/penawaran', '/bisnis#unduhan', '/kontak', '/berita'], $this->urls($section));

        // Admin mengurutkan ulang kartu: dibiarkan.
        $this->setItems($section, [$seededOld[1], $seededOld[0], $seededOld[2], $seededOld[3]]);
        $migration->up();
        $this->assertSame(['/permintaan/penawaran', '/catalog', '/bisnis#unduhan', '/kontak'], $this->urls($section));

        // Admin mengganti judul kartu penawaran: URL-nya tidak diubah migrasi.
        $renamed = $seededOld[1];
        $renamed['title'] = ['id' => 'Tanya harga', 'en' => 'Ask for a price'];
        $this->setItems($section, [$seededOld[0], $renamed, $seededOld[2], $seededOld[3]]);
        $migration->up();
        $this->assertSame(['/catalog', '/kontak', '/bisnis#unduhan', '/kontak'], $this->urls($section));

        // Susunan seeder: kartu sampel disisipkan sesudah kartu penawaran, sekali saja.
        $this->setItems($section, $seededOld);
        $migration->up();
        $migration->up();
        $this->assertSame(['/catalog', '/permintaan/penawaran', '/permintaan/sampel', '/bisnis#unduhan', '/kontak'], $this->urls($section));
    }

    public function test_rollback_keeps_show_logos_the_admin_turned_off(): void
    {
        $sustainability = $this->section('keberlanjutan', 'pelanggan');
        $partnership = $this->section('kemitraan', 'pelanggan');
        $content = $partnership->content;
        $content['show_logos'] = false;
        $partnership->update(['content' => $content]);
        $this->assertTrue($sustainability->content['show_logos']);

        (new \AddPartnershipButtonToCustomerLogos())->down();

        // false = pilihan admin, tetap ada; true = isian migrasi, dicabut (kunci hilang tetap dibaca true).
        $this->assertFalse($partnership->fresh()->content['show_logos']);
        $this->assertArrayNotHasKey('show_logos', $sustainability->fresh()->content);

        (new \AddPartnershipButtonToCustomerLogos())->up();
        $this->assertFalse($partnership->fresh()->content['show_logos']);
        $this->assertTrue($sustainability->fresh()->content['show_logos']);
    }
}
