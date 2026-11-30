<?php

namespace Tests\Feature\Commerce;

use App\Models\FactoryLocation;
use App\Models\Order;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\Support\CommerceFixtures;
use Tests\TestCase;

// Setting commerce 2026-11-30: allow_multi_factory_orders (bawaan true; mati = 422 MIXED_FACTORIES) dan
// rfq_offer_allow_voucher (diuji di RfqOfferTest karena butuh penawaran). Keduanya terbaca di /commerce/config.
class OrderSettingsRulesTest extends TestCase
{
    use RefreshDatabase, CommerceFixtures;

    public function test_multi_factory_orders_follow_the_setting(): void
    {
        Mail::fake();
        $this->setUpCommerce();
        $morawa = FactoryLocation::where('code', 'tanjung-morawa')->firstOrFail();
        $bamban = FactoryLocation::where('code', 'sei-bamban')->firstOrFail();
        $category = $this->makeCategory(['slug' => 'barang-karet']);
        $atDefault = $this->makeProduct(['slug' => 'sarung-egrek', 'factory_location_id' => null], 50, $category);
        $atMorawa = $this->makeProduct(['slug' => 'rubber-ring', 'factory_location_id' => $morawa->id], 50, $category);
        $atBamban = $this->makeProduct(['slug' => 'rubber-membrane', 'factory_location_id' => $bamban->id], 50, $category);
        $mixed = [['productSlug' => $atMorawa->slug, 'qty' => 1], ['productSlug' => $atBamban->slug, 'qty' => 1]];

        // Bawaan: boleh dua pabrik (perilaku lama).
        $this->getJson('/api/v1/commerce/config')->assertOk()
            ->assertJsonPath('data.allowMultiFactoryOrders', true)
            ->assertJsonPath('data.rfqOfferAllowVoucher', true);
        $this->actingAs($this->buyer)->postJson('/api/v1/cart/quote', ['items' => $mixed])->assertOk();

        $admin = $this->superAdmin();
        $this->actingAs($admin)->putJson('/api/v1/admin/settings', ['allowMultiFactoryOrders' => false, 'rfqOfferAllowVoucher' => false])
            ->assertOk()
            ->assertJsonPath('data.allowMultiFactoryOrders', false)
            ->assertJsonPath('data.rfqOfferAllowVoucher', false);
        $this->actingAs($admin)->putJson('/api/v1/admin/settings', ['allowMultiFactoryOrders' => 'nanti'])->assertStatus(422);
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/commerce/config')->assertJsonPath('data.allowMultiFactoryOrders', false);

        $this->actingAs($this->buyer)->postJson('/api/v1/cart/quote', ['items' => $mixed])
            ->assertStatus(422)
            ->assertJsonPath('code', 'MIXED_FACTORIES')
            ->assertJsonCount(2, 'meta.factories')
            ->assertJsonPath('meta.factories.0.code', 'tanjung-morawa')
            ->assertJsonPath('meta.factories.1.code', 'sei-bamban')
            ->assertJsonPath('meta.factories.1.items.0.productSlug', 'rubber-membrane');

        $this->actingAs($this->buyer)->postJson('/api/v1/customer/orders', $this->checkoutPayload($atMorawa, 1, ['items' => $mixed]), ['Idempotency-Key' => '4d0e7a1c-3333-4c3b-9a1b-000000000001'])
            ->assertStatus(422)->assertJsonPath('code', 'MIXED_FACTORIES');
        $this->assertSame(0, Order::count());

        // Produk tanpa pabrik = pabrik bawaan (Tanjung Morawa): satu kelompok dengan produk Morawa.
        $same = [['productSlug' => $atDefault->slug, 'qty' => 1], ['productSlug' => $atMorawa->slug, 'qty' => 1]];
        $this->actingAs($this->buyer)->postJson('/api/v1/cart/quote', ['items' => $same])->assertOk();
        $order = $this->placeOrder($atDefault, 1, ['items' => $same]);
        $this->assertSame(2, $order->items()->count());
    }
}
