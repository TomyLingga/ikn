<?php

namespace Tests\Feature\Commerce;

use App\Models\Order;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\CommerceFixtures;
use Tests\TestCase;

// ASUMSI A-102: satu kategori per order (keranjang campuran 422 MIXED_CATEGORIES). Penomoran invoice per kategori kini
// memakai pola nomor (ASUMSI A-113), lihat InvoiceNumberTemplateTest.
class InvoicePerCategoryTest extends TestCase
{
    use RefreshDatabase, CommerceFixtures;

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
}
