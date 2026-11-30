<?php

namespace Tests\Feature\Commerce;

use App\Models\Category;
use App\Services\Commerce\InvoiceNumberGenerator;
use Database\Seeders\CatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Tests\Support\CommerceFixtures;
use Tests\TestCase;

// Prefix invoice Resiprene = RES (keputusan pemilik 2026-11-30, A-102); barang karet tetap memakai prefix umum.
class ResipreneInvoicePrefixTest extends TestCase
{
    use RefreshDatabase, CommerceFixtures;

    public function test_resiprene_orders_get_res_invoice_numbers(): void
    {
        Mail::fake();
        $this->setUpCommerce();
        $this->commerceSettings(['invoice_prefix' => 'PMS/X/INV/RA']);
        $resiprene = $this->makeCategory(['slug' => 'resiprene', 'invoice_prefix' => CatalogSeeder::RESIPRENE_INVOICE_PREFIX]);
        $articles = $this->makeCategory(['slug' => 'rubber-articles']);

        Carbon::setTestNow(Carbon::parse('2026-11-30 10:00', config('app.timezone')));
        try {
            $first = $this->payOrder($this->placeOrder($this->makeProduct([], 50, $resiprene), 1));
            $general = $this->payOrder($this->placeOrder($this->makeProduct([], 50, $articles), 1));
        } finally {
            Carbon::setTestNow();
        }

        $this->assertSame('RES/1/XI/2026', $first->invoice_number);
        $this->assertSame('PMS/X/INV/RA/1/XI/2026', $general->invoice_number);
        // Urutan berjalan per bulan per prefix: bulan berikutnya mulai dari 1 lagi.
        $this->assertSame('RES/1/XII/2026', app(InvoiceNumberGenerator::class)->next(Carbon::parse('2026-12-01 09:00', config('app.timezone')), 'RES'));
    }

    public function test_migration_fills_only_an_empty_resiprene_prefix(): void
    {
        $resiprene = Category::create(['slug' => 'resiprene', 'name' => ['id' => 'Resiprene'], 'is_active' => true]);
        $articles = Category::create(['slug' => 'rubber-articles', 'name' => ['id' => 'Aneka Barang Karet'], 'is_active' => true]);
        $migration = new \SetResipreneInvoicePrefix();

        $migration->up();
        $this->assertSame('RES', $resiprene->fresh()->invoice_prefix);
        $this->assertNull($articles->fresh()->invoice_prefix);

        $migration->down();
        $this->assertNull($resiprene->fresh()->invoice_prefix);

        $resiprene->update(['invoice_prefix' => 'PMS/X/INV/RSP']);
        $migration->up();
        $this->assertSame('PMS/X/INV/RSP', $resiprene->fresh()->invoice_prefix);
        $migration->down();
        $this->assertSame('PMS/X/INV/RSP', $resiprene->fresh()->invoice_prefix);
    }

    // 000550 berjalan sesudah 000540: kategori kosong lain diisi prefix umum yang berlaku; Resiprene tetap RES.
    public function test_empty_category_prefixes_are_filled_from_the_global_setting(): void
    {
        $resiprene = Category::create(['slug' => 'resiprene', 'name' => ['id' => 'Resiprene'], 'is_active' => true]);
        $articles = Category::create(['slug' => 'rubber-articles', 'name' => ['id' => 'Aneka Barang Karet'], 'is_active' => true]);
        $custom = Category::create(['slug' => 'lain', 'name' => ['id' => 'Lain'], 'is_active' => true, 'invoice_prefix' => 'LAIN']);
        $this->commerceSettings(['invoice_prefix' => 'PMS/X/INV/RA']);

        (new \SetResipreneInvoicePrefix())->up();
        $fill = new \FillCategoryInvoicePrefixes();
        $fill->up();
        $this->assertSame('RES', $resiprene->fresh()->invoice_prefix);
        $this->assertSame('PMS/X/INV/RA', $articles->fresh()->invoice_prefix);
        $this->assertSame('LAIN', $custom->fresh()->invoice_prefix);

        $fill->down();
        $this->assertNull($articles->fresh()->invoice_prefix);
        $this->assertSame('RES', $resiprene->fresh()->invoice_prefix);
        $this->assertSame('LAIN', $custom->fresh()->invoice_prefix);
    }

    public function test_catalog_seeder_sets_both_category_prefixes(): void
    {
        $this->seed(\Database\Seeders\FactoryLocationSeeder::class);
        \Illuminate\Support\Facades\Storage::fake('public');
        $this->seed(CatalogSeeder::class);
        $this->assertSame('RES', Category::where('slug', 'resiprene')->value('invoice_prefix'));
        $this->assertSame('PMS/X/INV/RA', Category::where('slug', 'rubber-articles')->value('invoice_prefix'));
    }
}
