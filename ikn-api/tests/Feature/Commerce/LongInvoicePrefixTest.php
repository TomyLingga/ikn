<?php

namespace Tests\Feature\Commerce;

use App\Models\Category;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\Support\CommerceFixtures;
use Tests\TestCase;

/**
 * Review 2026-11-30, diperbarui untuk pola nomor (ASUMSI A-113): pola terpanjang yang lolos validasi (hasil 64 karakter
 * dengan nomor urut 6 digit) dan pola turunan prefix cadangan 40 karakter tidak boleh membuat verifikasi pembayaran gagal
 * (22001) karena orders.invoice_number varchar(64).
 */
class LongInvoicePrefixTest extends TestCase
{
    use RefreshDatabase, CommerceFixtures;

    public function test_longest_accepted_templates_fit_in_the_invoice_number_column(): void
    {
        Mail::fake();
        $this->setUpCommerce();
        $general = str_repeat('G', 18).'/INV/'.str_repeat('H', 17); // prefix cadangan 40 karakter
        $this->commerceSettings(['invoice_prefix' => $general]);
        $template = str_repeat('K', 47).'/{urut}/{romawi}/{tahun}'; // 47 + 1 + 6 + 1 + 4 + 1 + 4 = 64
        $others = ['invoiceNumberExport' => 'E/{urut}/{romawi}/{tahun}', 'proformaNumberExport' => 'P/{urut}/{romawi}/{tahun}'];
        $admin = $this->adminWith(['categories']);
        $id = $this->actingAs($admin)->postJson('/api/v1/admin/categories', ['name' => ['id' => 'Panjang'], 'invoiceNumberLocal' => $template] + $others)
            ->assertStatus(201)->json('data.id');
        $this->actingAs($admin)->putJson('/api/v1/admin/categories/'.$id, ['name' => ['id' => 'Panjang'], 'invoiceNumberLocal' => 'K'.$template] + $others)
            ->assertStatus(422)->assertJsonValidationErrors(['invoiceNumberLocal']);
        $this->app['auth']->forgetGuards();

        $long = $this->makeProduct([], 50, Category::find($id));
        $orphan = $this->placeOrder($this->makeProduct([], 50, $this->makeCategory(['slug' => 'tanpa-pola'])), 1);

        $first = $this->payOrder($this->placeOrder($long, 1));
        $second = $this->payOrder($orphan);

        $this->assertSame('paid', $first->status);
        $this->assertStringStartsWith(str_repeat('K', 47).'/001/', $first->invoice_number);
        $this->assertStringStartsWith($general.'/001/', $second->invoice_number);
    }
}
