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

// Putaran 2026-11-30 (agen D): tombol ke Kemitraan + opsi show_logos di customer_logos, kartu minta penawaran/sampel
// di Kemitraan, tautan formulir permintaan di footer. Migrasi data (pola A-59) dibalik lalu dijalankan ulang di atas isi seeder.
class RequestEntryPointsTest extends TestCase
{
    use RefreshDatabase;

    private function seedSite(): void
    {
        Storage::fake('public');
        $this->seed(MediaSeeder::class);
        $this->seed(MenuSeeder::class);
        $this->seed(CmsPageSeeder::class);
    }

    private function section(string $slug, string $key): PageSection
    {
        return Page::where('slug', $slug)->firstOrFail()->sections()->where('key', $key)->firstOrFail();
    }

    public function test_customer_logos_button_only_on_sustainability_and_migration_round_trips(): void
    {
        $this->seedSite();
        $sustainability = $this->section('keberlanjutan', 'pelanggan');
        $partnership = $this->section('kemitraan', 'pelanggan');

        $this->assertSame('/kemitraan#pelanggan', $sustainability->content['cta_url']);
        $this->assertSame('Lihat semua pelanggan', $sustainability->content['cta_label']['id']);
        $this->assertTrue($sustainability->content['show_logos']);
        $this->assertArrayNotHasKey('cta_url', $partnership->content);

        $migration = new \AddPartnershipButtonToCustomerLogos();
        $migration->down();
        $this->assertArrayNotHasKey('cta_url', $sustainability->fresh()->content);
        $this->assertArrayNotHasKey('show_logos', $partnership->fresh()->content);

        $migration->up();
        $this->assertSame('/kemitraan#pelanggan', $sustainability->fresh()->content['cta_url']);
        $this->assertSame('See all customers', $sustainability->fresh()->content['cta_label']['en']);
        $this->assertTrue($partnership->fresh()->content['show_logos']);
        $this->assertArrayNotHasKey('cta_url', $partnership->fresh()->content);

        // Tombol yang sudah diubah admin tidak ditimpa.
        $content = $sustainability->fresh()->content;
        $content['cta_label'] = ['id' => 'Mitra kami', 'en' => 'Our partners'];
        $content['cta_url'] = '/kontak';
        $sustainability->update(['content' => $content]);
        $migration->up();
        $this->assertSame('/kontak', $sustainability->fresh()->content['cta_url']);

        // Publik: field ikut terkirim.
        $public = collect($this->getJson('/api/v1/content/pages/keberlanjutan')->assertOk()->json('data.sections'))->firstWhere('key', 'pelanggan');
        $this->assertTrue($public['content']['show_logos']);
    }

    public function test_show_logos_defaults_to_true_and_can_be_turned_off(): void
    {
        $this->seedSite();
        $section = $this->section('kemitraan', 'pelanggan');
        $content = $section->content;
        unset($content['show_logos']);
        $admin = $this->superAdmin();

        // Isi lama tanpa field = bawaan true.
        $this->actingAs($admin)->putJson('/api/v1/admin/sections/'.$section->id, ['content' => $content])
            ->assertOk()->assertJsonPath('data.content.show_logos', true);

        $content['show_logos'] = false;
        $content['cta_label'] = ['id' => 'Hubungi kami', 'en' => 'Contact us'];
        $content['cta_url'] = '/kontak';
        $this->actingAs($admin)->putJson('/api/v1/admin/sections/'.$section->id, ['content' => $content])
            ->assertOk()
            ->assertJsonPath('data.content.show_logos', false)
            ->assertJsonPath('data.content.cta_url', '/kontak');

        $content['cta_label'] = ['id' => str_repeat('a', 41), 'en' => ''];
        $this->actingAs($admin)->putJson('/api/v1/admin/sections/'.$section->id, ['content' => $content])->assertStatus(422);
    }

    public function test_partnership_request_cards_and_migration_round_trip(): void
    {
        $this->seedSite();
        // Keadaan sebelum kartu "Lacak permintaan" (2026_12_01_000140), yang diuji di RequestTrackingEntryTest.
        (new \AddRequestTrackingCardToPartnershipPage())->down();
        $section = $this->section('kemitraan', 'permintaan-produk');
        $urls = fn () => array_column($section->fresh()->content['items'], 'url');

        $this->assertSame(['/catalog', '/permintaan/penawaran', '/permintaan/sampel', '/bisnis#unduhan', '/kontak'], $urls());

        $migration = new \AddRequestCardsToPartnershipPage();
        $migration->down();
        $this->assertSame(['/catalog', '/kontak', '/bisnis#unduhan', '/kontak'], $urls());

        $migration->up();
        $this->assertSame(['/catalog', '/permintaan/penawaran', '/permintaan/sampel', '/bisnis#unduhan', '/kontak'], $urls());
        $this->assertSame('flask', $section->fresh()->content['items'][2]['icon']);

        $migration->up(); // idempoten
        $this->assertCount(5, $section->fresh()->content['items']);
    }

    public function test_footer_menu_gets_request_links_without_touching_the_navbar(): void
    {
        $this->seedSite();
        // Keadaan sebelum tautan "Lacak Permintaan" (2026_12_01_000130), yang diuji di RequestTrackingEntryTest.
        (new \AddRequestTrackingLinkToFooterMenu())->down();
        $footerUrls = fn () => array_column($this->getJson('/api/v1/content/menus/footer')->assertOk()->json('data.items'), 'url');
        $headerBefore = $this->getJson('/api/v1/content/menus/header')->json('data.items');
        $expected = ['/', '/tentang', '/bisnis', '/kualitas', '/keberlanjutan', '/media', '/kemitraan', '/permintaan/penawaran', '/permintaan/sampel', '/kontak'];

        $this->assertSame($expected, $footerUrls());

        $migration = new \AddRequestLinksToFooterMenu();
        $migration->down();
        $this->assertSame(['/', '/tentang', '/bisnis', '/kualitas', '/keberlanjutan', '/media', '/kemitraan', '/kontak'], $footerUrls());

        $migration->up();
        $this->assertSame($expected, $footerUrls());
        $migration->up(); // idempoten
        $this->assertSame($expected, $footerUrls());
        $this->assertSame(2, Menu::where('location', 'footer')->first()->items()->whereIn('key', ['minta-penawaran', 'minta-sampel'])->count());
        $this->assertSame($headerBefore, $this->getJson('/api/v1/content/menus/header')->json('data.items'));
    }
}
