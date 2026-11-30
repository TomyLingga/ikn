<?php

namespace Tests\Feature\Cms;

use App\Models\Page;
use Database\Seeders\CmsPageSeeder;
use Database\Seeders\MediaSeeder;
use Database\Seeders\MenuSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

// customer_map show_customers (permintaan klien 2026-11-30): nama pelanggan tidak terbit kecuali diaktifkan admin.
class CustomerMapPrivacyTest extends TestCase
{
    use RefreshDatabase;

    private function content(array $extra = []): array
    {
        return $extra + [
            'heading' => ['id' => 'Pelanggan', 'en' => 'Customers'],
            'items' => [
                ['region' => 'europe', 'country' => ['id' => 'Italia', 'en' => 'Italy'], 'geo' => ['lat' => 45.46, 'lng' => 9.19], 'customers' => [
                    ['name' => 'Rahasia Satu', 'geo' => ['lat' => 44.5, 'lng' => 11.3]],
                    ['name' => 'Rahasia Dua'],
                ]],
                // Negara tanpa titik: pin negara memakai titik pelanggan pertama, dibulatkan 1 desimal.
                ['region' => 'asia', 'country' => ['id' => 'Vietnam', 'en' => 'Vietnam'], 'customers' => [
                    ['name' => 'Rahasia Tiga', 'geo' => ['lat' => 10.823456, 'lng' => 106.629876]],
                ]],
            ],
        ];
    }

    private function createSection(array $content): array
    {
        $page = Page::create(['slug' => 'kemitraan', 'title' => ['id' => 'Kemitraan'], 'status' => Page::STATUS_PUBLISHED]);

        return $this->actingAs($this->adminWith(['cms']))
            ->postJson("/api/v1/admin/pages/{$page->id}/sections", ['key' => 'peta', 'type' => 'customer_map', 'content' => $content])
            ->assertCreated()
            ->json('data');
    }

    public function test_names_are_stripped_from_the_public_payload_by_default(): void
    {
        $section = $this->createSection($this->content());
        $this->assertFalse($section['content']['show_customers']);

        $public = $this->getJson('/api/v1/content/pages/kemitraan')->assertOk();
        $this->assertStringNotContainsString('Rahasia', $public->getContent());
        $items = $public->json('data.sections.0.content.items');
        $this->assertSame([[], []], array_column($items, 'customers'));
        $this->assertSame(['lat' => 45.46, 'lng' => 9.19], $items[0]['geo']);
        $this->assertSame(['lat' => 10.8, 'lng' => 106.6], $items[1]['geo']);

        // Admin tetap menerima data lengkap.
        $page = Page::where('slug', 'kemitraan')->first();
        $admin = $this->actingAs($this->adminWith(['cms']))->getJson("/api/v1/admin/pages/{$page->id}")->assertOk();
        $this->assertSame(['Rahasia Satu', 'Rahasia Dua'], array_column($admin->json('data.sections.0.content.items.0.customers'), 'name'));
    }

    public function test_names_are_public_when_switched_on(): void
    {
        $section = $this->createSection($this->content());

        $this->actingAs($this->adminWith(['cms']))
            ->putJson('/api/v1/admin/sections/'.$section['id'], ['content' => $this->content(['show_customers' => true])])
            ->assertOk()
            ->assertJsonPath('data.content.show_customers', true);

        $items = $this->getJson('/api/v1/content/pages/kemitraan')->assertOk()->json('data.sections.0.content.items');
        $this->assertSame(['Rahasia Satu', 'Rahasia Dua'], array_column($items[0]['customers'], 'name'));
        $this->assertSame(['lat' => null, 'lng' => null], $items[1]['geo']);
    }

    public function test_show_customers_is_part_of_the_schema_and_normalized_to_boolean(): void
    {
        $fields = $this->actingAs($this->adminWith(['cms']))->getJson('/api/v1/admin/cms/section-types')
            ->assertOk()->json('data.types.customer_map.fields');
        $this->assertSame('boolean', $fields['show_customers']['type'] ?? null);

        // Field boolean dinormalkan sebelum validasi (SectionRegistry): nilai selain true/"1"/"true" disimpan false.
        $section = $this->createSection($this->content(['show_customers' => 'ya']));
        $this->assertFalse($section['content']['show_customers']);
        $this->assertSame([], $this->getJson('/api/v1/content/pages/kemitraan')->json('data.sections.0.content.items.0.customers'));
    }

    public function test_seeded_partnership_page_shows_countries_only(): void
    {
        Storage::fake('public');
        $this->seed(MediaSeeder::class);
        $this->seed(MenuSeeder::class);
        $this->seed(CmsPageSeeder::class);

        $body = $this->getJson('/api/v1/content/pages/kemitraan')->assertOk()->getContent();
        foreach (['Tesa Tape', 'Promaflex', 'Eigenmann', 'Unichem', 'Hanval'] as $name) {
            $this->assertStringNotContainsString($name, $body);
        }
        $this->assertStringContainsString('Italia', $body);
    }
}
