<?php

namespace Tests\Feature\Commerce;

use App\Models\Category;
use App\Models\Order;
use App\Services\Commerce\InvoiceNumberGenerator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\Support\CommerceFixtures;
use Tests\TestCase;

// ASUMSI A-102: satu kategori per order (keranjang campuran 422 MIXED_CATEGORIES) dan nomor invoice per prefix kategori.
class InvoicePerCategoryTest extends TestCase
{
    use RefreshDatabase, CommerceFixtures;

    private function roman(): string
    {
        $now = now()->setTimezone(config('app.timezone'));

        return '/'.InvoiceNumberGenerator::ROMAN_MONTHS[$now->month - 1].'/'.$now->format('Y');
    }

    public function test_mixed_category_cart_is_rejected_by_quote_and_checkout(): void
    {
        $this->setUpCommerce();
        $resiprene = $this->makeCategory(['slug' => 'resiprene', 'name' => ['id' => 'Resiprene', 'en' => 'Resiprene']]);
        $articles = $this->makeCategory(['slug' => 'barang-karet', 'name' => ['id' => 'Barang Karet', 'en' => 'Rubber Articles']]);
        $a = $this->makeProduct(['slug' => 'resiprene-35'], 50, $resiprene);
        $b = $this->makeProduct(['slug' => 'sarung-egrek'], 50, $articles);
        $c = $this->makeProduct(['slug' => 'rubber-ring'], 50, $articles);

        $mixed = [['productSlug' => $a->slug, 'qty' => 1], ['productSlug' => $b->slug, 'qty' => 1], ['productSlug' => $c->slug, 'qty' => 2]];

        $this->actingAs($this->buyer)->postJson('/api/v1/cart/quote', ['items' => $mixed])
            ->assertStatus(422)
            ->assertJsonPath('code', 'MIXED_CATEGORIES')
            ->assertJsonCount(2, 'meta.categories')
            ->assertJsonPath('meta.categories.0.slug', 'resiprene')
            ->assertJsonPath('meta.categories.1.slug', 'barang-karet')
            ->assertJsonPath('meta.categories.1.items.1.productSlug', 'rubber-ring');

        $this->actingAs($this->buyer)->postJson('/api/v1/customer/orders', $this->checkoutPayload($a, 1, ['items' => $mixed]), ['Idempotency-Key' => '4d0e7a1c-2222-4c3b-9a1b-000000000001'])
            ->assertStatus(422)->assertJsonPath('code', 'MIXED_CATEGORIES');
        $this->assertSame(0, Order::count());
        $this->assertSame(50, $a->fresh()->available);

        // Satu kategori: quote memberi categoryId, checkout menyimpannya di order.
        $single = [['productSlug' => $b->slug, 'qty' => 1], ['productSlug' => $c->slug, 'qty' => 1]];
        $this->actingAs($this->buyer)->postJson('/api/v1/cart/quote', ['items' => $single])
            ->assertOk()->assertJsonPath('data.categoryId', $articles->id);
        $order = $this->placeOrder($b, 1, ['items' => $single]);
        $this->assertSame($articles->id, (int) $order->category_id);
        $this->actingAs($this->buyer)->getJson('/api/v1/customer/orders/'.$order->number)
            ->assertOk()->assertJsonPath('data.category.slug', 'barang-karet');
    }

    public function test_invoice_numbers_follow_category_prefix_with_a_sequence_per_prefix(): void
    {
        Mail::fake();
        $this->setUpCommerce();
        $this->commerceSettings(['invoice_prefix' => 'PMS/X/INV/RA']);
        $withPrefix = $this->makeCategory(['slug' => 'resiprene', 'invoice_prefix' => 'PMS/X/INV/RSP']);
        $withoutPrefix = $this->makeCategory(['slug' => 'barang-karet']);
        $rsp = $this->makeProduct([], 50, $withPrefix);
        $ra = $this->makeProduct([], 50, $withoutPrefix);
        $suffix = $this->roman();

        // Invoice lama bulan ini dengan prefix umum tetap dihitung untuk prefix umum saja.
        $legacy = $this->placeOrder($ra, 1);
        $legacy->forceFill(['invoice_number' => 'PMS/X/INV/RA/7'.$suffix])->save();

        $first = $this->payOrder($this->placeOrder($rsp, 1));
        $second = $this->payOrder($this->placeOrder($rsp, 1));
        $general = $this->payOrder($this->placeOrder($ra, 1));

        $this->assertSame('PMS/X/INV/RSP/1'.$suffix, $first->invoice_number);
        $this->assertSame('PMS/X/INV/RSP/2'.$suffix, $second->invoice_number);
        $this->assertSame('PMS/X/INV/RA/8'.$suffix, $general->invoice_number);

        // Prefix kategori diubah admin: invoice yang sudah terbit tidak berubah, order berikutnya memakai prefix baru.
        $admin = $this->adminWith(['categories']);
        $this->actingAs($admin)->putJson('/api/v1/admin/categories/'.$withPrefix->id, [
            'name' => ['id' => 'Resiprene'], 'invoicePrefix' => ' /RSP/INV/ ',
        ])->assertOk()->assertJsonPath('data.invoicePrefix', 'RSP/INV');
        $this->actingAs($admin)->putJson('/api/v1/admin/categories/'.$withPrefix->id, ['name' => ['id' => 'Resiprene'], 'invoicePrefix' => 'bad%prefix'])
            ->assertStatus(422)->assertJsonValidationErrors(['invoicePrefix']);
        $this->app['auth']->forgetGuards();
        $third = $this->payOrder($this->placeOrder($rsp, 1));
        $this->assertSame('RSP/INV/1'.$suffix, $third->invoice_number);
        $this->assertSame('PMS/X/INV/RSP/1'.$suffix, $first->fresh()->invoice_number);

        // Prefix dikosongkan = kembali ke prefix umum, urutan berlanjut dari nomor prefix umum.
        Category::whereKey($withPrefix->id)->update(['invoice_prefix' => null]);
        $fourth = $this->payOrder($this->placeOrder($rsp, 1));
        $this->assertSame('PMS/X/INV/RA/9'.$suffix, $fourth->invoice_number);

        // Bulan berikutnya: urutan tiap prefix mulai dari 1 lagi.
        $generator = app(InvoiceNumberGenerator::class);
        $next = now()->addMonthNoOverflow()->startOfMonth()->addDays(2);
        $nextSuffix = '/'.InvoiceNumberGenerator::ROMAN_MONTHS[$next->copy()->setTimezone(config('app.timezone'))->month - 1].'/'.$next->format('Y');
        $this->assertSame('RSP/INV/1'.$nextSuffix, $generator->next($next, 'RSP/INV'));
        $this->assertSame('PMS/X/INV/RA/1'.$nextSuffix, $generator->next($next, null));

        // Order lama tanpa kategori (campuran) memakai prefix umum.
        $orphan = $this->placeOrder($ra, 1);
        $orphan->forceFill(['category_id' => null])->save();
        $this->assertSame('PMS/X/INV/RA/10'.$suffix, $generator->forOrder($orphan->fresh()));
    }

    public function test_invoice_lock_is_held_per_prefix_until_the_transaction_ends(): void
    {
        $this->setUpCommerce();
        $this->commerceSettings(['invoice_prefix' => 'PMS/X/INV/RA']);
        config(['database.connections.pgsql_probe' => config('database.connections.pgsql')]);
        $probe = DB::connection('pgsql_probe');
        $tryLock = fn (string $prefix) => (bool) $probe->selectOne('SELECT pg_try_advisory_xact_lock(hashtext(?)) AS ok', [InvoiceNumberGenerator::LOCK_KEY.':'.$prefix])->ok;

        // Test berjalan di dalam transaksi RefreshDatabase: kunci prefix RSP dipegang sampai transaksi itu selesai, jadi
        // penerbitan bersamaan dengan prefix yang sama di koneksi lain menunggu; prefix lain tidak ikut terkunci.
        app(InvoiceNumberGenerator::class)->next(null, 'RSP');
        $this->assertFalse($tryLock('RSP'));
        $this->assertTrue($tryLock('PMS/X/INV/RA'));
        $probe->disconnect();
    }

    public function test_admin_category_form_saves_invoice_prefix_and_public_api_hides_it(): void
    {
        $admin = $this->adminWith(['categories']);
        $id = $this->actingAs($admin)->postJson('/api/v1/admin/categories', ['name' => ['id' => 'Resiprene'], 'invoicePrefix' => 'RSP'])
            ->assertStatus(201)->assertJsonPath('data.invoicePrefix', 'RSP')->json('data.id');
        // Prefix wajib per kategori (2026-11-30): kosong, hanya garis miring/spasi, atau tidak dikirim = 422.
        foreach (['', ' / ', null] as $empty) {
            $this->actingAs($admin)->putJson('/api/v1/admin/categories/'.$id, ['name' => ['id' => 'Resiprene'], 'invoicePrefix' => $empty])
                ->assertStatus(422)->assertJsonValidationErrors(['invoicePrefix']);
        }
        $this->actingAs($admin)->postJson('/api/v1/admin/categories', ['name' => ['id' => 'Tanpa prefix']])
            ->assertStatus(422)->assertJsonValidationErrors(['invoicePrefix']);
        $this->actingAs($admin)->putJson('/api/v1/admin/categories/'.$id, ['name' => ['id' => 'Resiprene'], 'invoicePrefix' => str_repeat('A', 41)])
            ->assertStatus(422)->assertJsonValidationErrors(['invoicePrefix']);
        $this->assertSame('RSP', Category::find($id)->invoice_prefix);

        $this->app['auth']->forgetGuards();
        $public = $this->getJson('/api/v1/catalog/categories')->assertOk()->json('data');
        $this->assertArrayNotHasKey('invoicePrefix', $public[0] ?? []);
    }
}
