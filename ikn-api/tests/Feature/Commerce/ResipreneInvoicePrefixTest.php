<?php

namespace Tests\Feature\Commerce;

use App\Models\Category;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\CommerceFixtures;
use Tests\TestCase;

// Migrasi data prefix invoice lama (A-102, 2026-11-30). Prefix kini hanya sumber migrasi pola nomor (ASUMSI A-113,
// InvoiceNumberTemplateTest); migrasi lama tetap diuji karena masih dijalankan pada basis data baru.
class ResipreneInvoicePrefixTest extends TestCase
{
    use RefreshDatabase, CommerceFixtures;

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
}
