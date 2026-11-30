<?php

namespace Tests\Feature\Commerce;

use App\Services\Commerce\InvoiceNumberGenerator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\Support\CommerceFixtures;
use Tests\TestCase;

/** Review 2026-11-30: prefix 40 karakter (batas validasi) tidak boleh membuat verifikasi pembayaran gagal (22001). */
class LongInvoicePrefixTest extends TestCase
{
    use RefreshDatabase, CommerceFixtures;

    public function test_forty_character_prefixes_fit_in_the_invoice_number_column(): void
    {
        Mail::fake();
        $this->setUpCommerce();
        $general = str_repeat('G', 18).'/INV/'.str_repeat('H', 17); // 40 karakter
        $categoryPrefix = str_repeat('K', 20).'/'.str_repeat('L', 19); // 40 karakter
        $this->assertSame(40, strlen($general));
        $this->assertSame(40, strlen($categoryPrefix));
        $this->commerceSettings(['invoice_prefix' => $general]);

        $withPrefix = $this->makeProduct([], 50, $this->makeCategory(['slug' => 'resiprene', 'invoice_prefix' => $categoryPrefix]));
        $withoutPrefix = $this->makeProduct([], 50, $this->makeCategory(['slug' => 'barang-karet']));

        $now = now()->setTimezone(config('app.timezone'));
        $suffix = '/'.InvoiceNumberGenerator::ROMAN_MONTHS[$now->month - 1].'/'.$now->format('Y');

        $first = $this->payOrder($this->placeOrder($withPrefix, 1));
        $second = $this->payOrder($this->placeOrder($withoutPrefix, 1));

        $this->assertSame('paid', $first->status);
        $this->assertSame($categoryPrefix.'/1'.$suffix, $first->fresh()->invoice_number);
        $this->assertSame($general.'/1'.$suffix, $second->fresh()->invoice_number);
    }
}
