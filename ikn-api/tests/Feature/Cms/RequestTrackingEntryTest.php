<?php

namespace Tests\Feature\Cms;

use App\Models\Menu;
use App\Models\Page;
use App\Models\PageSection;
use Database\Seeders\CmsPageSeeder;
use Database\Seeders\MediaSeeder;
use Database\Seeders\MenuSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

// Permintaan pemilik 2026-12-01: tamu butuh jalan ke halaman lacak /permintaan. Footer "Lacak Permintaan" dan kartu
// "Lacak permintaan" di Kemitraan (migrasi data 2026_12_01_000130/000140, pola A-59). Navbar tidak berubah.
class RequestTrackingEntryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        $this->seed(MediaSeeder::class);
        $this->seed(MenuSeeder::class);
        $this->seed(CmsPageSeeder::class);
    }

    private function section(): PageSection
    {
        return Page::where('slug', 'kemitraan')->firstOrFail()->sections()->where('key', 'permintaan-produk')->firstOrFail();
    }

    private function urls(): array
    {
        return array_column($this->section()->fresh()->content['items'], 'url');
    }

    private function footerUrls(): array
    {
        return array_column($this->getJson('/api/v1/content/menus/footer')->assertOk()->json('data.items'), 'url');
    }

    public function test_footer_link_round_trip_and_navbar_untouched(): void
    {
        $header = $this->getJson('/api/v1/content/menus/header')->json('data.items');
        $expected = ['/', '/tentang', '/bisnis', '/kualitas', '/keberlanjutan', '/media', '/kemitraan', '/permintaan/penawaran', '/permintaan/sampel', '/permintaan', '/kontak'];
        $this->assertSame($expected, $this->footerUrls());
        $this->assertSame('Lacak Permintaan', Menu::where('location', 'footer')->first()->items()->where('key', 'lacak-permintaan')->value('label')['id']);

        $migration = new \AddRequestTrackingLinkToFooterMenu();
        $migration->down();
        $this->assertNotContains('/permintaan', $this->footerUrls());
        $migration->up();
        $migration->up(); // idempoten
        $this->assertSame($expected, $this->footerUrls());

        // Footer yang sudah disunting admin (tautan sampel dihapus): tidak disentuh.
        $migration->down();
        Menu::where('location', 'footer')->first()->items()->where('key', 'minta-sampel')->delete();
        $migration->up();
        $this->assertNotContains('/permintaan', $this->footerUrls());

        $this->assertSame($header, $this->getJson('/api/v1/content/menus/header')->json('data.items'));
    }

    public function test_partnership_tracking_card_round_trip_and_guard(): void
    {
        $expected = ['/catalog', '/permintaan/penawaran', '/permintaan/sampel', '/permintaan', '/bisnis#unduhan', '/kontak'];
        $this->assertSame($expected, $this->urls());

        $migration = new \AddRequestTrackingCardToPartnershipPage();
        $migration->down();
        $this->assertSame(['/catalog', '/permintaan/penawaran', '/permintaan/sampel', '/bisnis#unduhan', '/kontak'], $this->urls());
        $migration->up();
        $migration->up(); // idempoten
        $this->assertSame($expected, $this->urls());
        $this->assertSame('search', $this->section()->fresh()->content['items'][3]['icon']);

        // Susunan yang disunting admin (kartu brosur dihapus): kartu lacak tidak disisipkan.
        $migration->down();
        $content = $this->section()->fresh()->content;
        array_splice($content['items'], 3, 1);
        $this->section()->update(['content' => $content]);
        $migration->up();
        $this->assertSame(['/catalog', '/permintaan/penawaran', '/permintaan/sampel', '/kontak'], $this->urls());
    }
}
