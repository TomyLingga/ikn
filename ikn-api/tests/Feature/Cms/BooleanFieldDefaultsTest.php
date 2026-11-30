<?php

namespace Tests\Feature\Cms;

use App\Models\Page;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

// Field boolean CMS yang tidak dikirim memakai `default` field (SectionRegistry::normalizeField), sama dengan form admin
// (ikn-fe components/admin/cms/schema.ts). Regresi review 2026-11-30: section customer_logos baru tersimpan show_logos=false.
class BooleanFieldDefaultsTest extends TestCase
{
    use RefreshDatabase;

    private function page(): Page
    {
        return Page::create(['slug' => 'uji-boolean', 'title' => ['id' => 'Uji'], 'status' => Page::STATUS_PUBLISHED]);
    }

    private function create(Page $page, string $key, string $type, array $content): array
    {
        return $this->actingAs($this->adminWith(['cms']))
            ->postJson("/api/v1/admin/pages/{$page->id}/sections", ['key' => $key, 'type' => $type, 'content' => $content])
            ->assertCreated()
            ->json('data.content');
    }

    public function test_schema_exposes_boolean_defaults(): void
    {
        $types = $this->actingAs($this->adminWith(['cms']))->getJson('/api/v1/admin/cms/section-types')->assertOk()->json('data.types');

        $this->assertTrue($types['customer_logos']['fields']['show_logos']['default']);
        $this->assertArrayNotHasKey('default', $types['customer_map']['fields']['show_customers']);
        $this->assertArrayNotHasKey('default', $types['page_header']['fields']['breadcrumb']);
    }

    public function test_missing_boolean_keys_use_the_field_default_on_create_and_update(): void
    {
        $page = $this->page();

        // Bawaan true: tidak dikirim = true, null = true, false eksplisit tetap false.
        $this->assertTrue($this->create($page, 'logo-a', 'customer_logos', [])['show_logos']);
        $this->assertTrue($this->create($page, 'logo-b', 'customer_logos', ['show_logos' => null])['show_logos']);
        $this->assertFalse($this->create($page, 'logo-c', 'customer_logos', ['show_logos' => false])['show_logos']);

        // Tanpa bawaan: tidak dikirim = false.
        $this->assertFalse($this->create($page, 'peta', 'customer_map', [])['show_customers']);
        $this->assertFalse($this->create($page, 'kepala', 'page_header', ['title' => ['id' => 'Judul', 'en' => '']])['breadcrumb']);

        // Update tanpa kunci: bawaan field, bukan false.
        $section = $page->sections()->where('key', 'logo-c')->firstOrFail();
        $this->actingAs($this->adminWith(['cms']))->putJson('/api/v1/admin/sections/'.$section->id, ['content' => ['layout' => 'grid']])
            ->assertOk()->assertJsonPath('data.content.show_logos', true);
    }
}
