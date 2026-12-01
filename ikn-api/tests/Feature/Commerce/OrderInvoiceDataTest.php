<?php

namespace Tests\Feature\Commerce;

use App\Models\Category;
use App\Models\Order;
use App\Services\Commerce\CheckoutService;
use App\Services\Payment\PaymentService;
use Database\Seeders\CatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\Support\CommerceFixtures;
use Tests\TestCase;

/**
 * Data cetakan invoice di order (ASUMSI A-113): nomor PO/kontrak dari checkout dan ubahan admin, rincian palet & batch
 * saat dikirim dan sesudahnya, profil invoice per kategori (format, penanda tangan, kop/kaki), HS code item.
 */
class OrderInvoiceDataTest extends TestCase
{
    use RefreshDatabase, CommerceFixtures;

    private function paidOrder(array $checkout = []): Order
    {
        Mail::fake();
        $this->setUpCommerce();
        $category = $this->makeCategory(['slug' => 'resiprene'] + CatalogSeeder::INVOICE_DOCUMENTS['resiprene']);
        $product = $this->makeProduct(['slug' => 'resiprene-35', 'unit' => 'kg', 'hs_code' => '39139090'], 1000, $category);

        return $this->payOrder($this->placeOrder($product, 10, $checkout));
    }

    public function test_customer_enters_po_number_at_checkout_and_admin_can_change_it(): void
    {
        Mail::fake();
        $this->setUpCommerce();
        $product = $this->makeProduct([], 50);
        $url = '/api/v1/customer/orders';

        // Tanggal tanpa nomor ditolak; format tanggal Y-m-d; nomor maksimal 64 karakter.
        $this->actingAs($this->buyer)->postJson($url, $this->checkoutPayload($product, 1, ['poDate' => '2026-03-09']), ['Idempotency-Key' => 'po-a'])
            ->assertStatus(422)->assertJsonValidationErrors(['poNumber']);
        $this->actingAs($this->buyer)->postJson($url, $this->checkoutPayload($product, 1, ['poNumber' => 'X', 'poDate' => '09-03-2026']), ['Idempotency-Key' => 'po-b'])
            ->assertStatus(422)->assertJsonValidationErrors(['poDate']);
        $this->actingAs($this->buyer)->postJson($url, $this->checkoutPayload($product, 1, ['poNumber' => str_repeat('9', 65)]), ['Idempotency-Key' => 'po-c'])
            ->assertStatus(422)->assertJsonValidationErrors(['poNumber']);

        $number = $this->actingAs($this->buyer)->postJson($url, $this->checkoutPayload($product, 1, ['poNumber' => '  4300084204 ', 'poDate' => '2026-03-09']), ['Idempotency-Key' => 'po-d'])
            ->assertCreated()->assertJsonPath('data.poNumber', '4300084204')->assertJsonPath('data.poDate', '2026-03-09')
            ->json('data.number');
        // Tanpa PO tetap boleh.
        $this->actingAs($this->buyer)->postJson($url, $this->checkoutPayload($product, 1), ['Idempotency-Key' => 'po-e'])
            ->assertCreated()->assertJsonPath('data.poNumber', null)->assertJsonPath('data.poDate', null);

        $admin = $this->adminWith(['orders']);
        $adminUrl = '/api/v1/admin/orders/'.$number.'/purchase-order';
        $this->actingAs($admin)->putJson($adminUrl, ['poNumber' => 'IKN.PPN/PRPNE/L/004/X/2025', 'poDate' => '2025-10-29'])
            ->assertOk()->assertJsonPath('data.poNumber', 'IKN.PPN/PRPNE/L/004/X/2025')->assertJsonPath('data.poDate', '2025-10-29');
        $this->assertDatabaseHas('audit_logs', ['user_id' => $admin->id, 'action' => 'PUT api/v1/admin/orders/{order}/purchase-order']);
        $this->actingAs($admin)->putJson($adminUrl, ['poDate' => '2025-10-29'])->assertStatus(422)->assertJsonValidationErrors(['poNumber']);
        // Dikosongkan = dihapus (tanggal ikut kosong).
        $this->actingAs($admin)->putJson($adminUrl, ['poNumber' => ''])->assertOk()->assertJsonPath('data.poNumber', null)->assertJsonPath('data.poDate', null);
        // Admin tanpa modul orders ditolak; customer tidak punya rute ini.
        $this->actingAs($this->adminWith(['news']))->putJson($adminUrl, ['poNumber' => 'X'])->assertForbidden();
        $this->actingAs($this->buyer)->putJson($adminUrl, ['poNumber' => 'X'])->assertForbidden();
    }

    public function test_pallet_rows_are_validated_saved_when_shipped_and_editable_afterwards(): void
    {
        $order = $this->paidOrder(['poNumber' => 'IKN.PPN/PRPNE/L/004/X/2025', 'poDate' => '2025-10-29']);
        $admin = $this->adminWith(['orders']);
        $packingUrl = '/api/v1/admin/orders/'.$order->number.'/packing';
        $statusUrl = '/api/v1/admin/orders/'.$order->number.'/status';

        // Sebelum dikirim: 409.
        $this->actingAs($admin)->putJson($packingUrl, ['pallets' => [['palletNo' => '143', 'batchNo' => '1060725', 'bags' => 40, 'netWeightKg' => 1000]]])
            ->assertStatus(409)->assertJsonPath('code', 'PACKING_NOT_ALLOWED');

        // Validasi baris: palet/batch salah satu wajib, angka tidak negatif, panjang teks.
        $ship = ['status' => 'shipped', 'courier' => 'JNE', 'trackingNumber' => 'JNE123'];
        $this->actingAs($admin)->postJson($statusUrl, $ship + ['pallets' => [['bags' => 40]]])
            ->assertStatus(422)->assertJsonValidationErrors(['pallets.0.palletNo', 'pallets.0.batchNo']);
        $this->actingAs($admin)->postJson($statusUrl, $ship + ['pallets' => [['palletNo' => '143', 'bags' => -1, 'netWeightKg' => 'berat']]])
            ->assertStatus(422)->assertJsonValidationErrors(['pallets.0.bags', 'pallets.0.netWeightKg']);
        $this->actingAs($admin)->postJson($statusUrl, $ship + ['pallets' => [['palletNo' => str_repeat('1', 31)]], 'sealNo' => str_repeat('S', 61)])
            ->assertStatus(422)->assertJsonValidationErrors(['pallets.0.palletNo', 'sealNo']);
        $this->assertSame(Order::STATUS_PAID, $order->fresh()->status);

        // Dikirim dengan rincian palet: disimpan, tidak masuk histori.
        $this->actingAs($admin)->postJson($statusUrl, ['status' => 'processing'])->assertOk();
        $this->actingAs($admin)->postJson($statusUrl, $ship + ['pallets' => [
            ['palletNo' => ' 143 ', 'batchNo' => '1060725 - 1150725', 'bags' => 40, 'netWeightKg' => 1000],
            ['palletNo' => '184', 'batchNo' => '1260825', 'bags' => '40', 'netWeightKg' => '1000.5'],
        ]])->assertOk()
            ->assertJsonPath('data.status', 'shipped')
            ->assertJsonCount(2, 'data.shipmentDetails.pallets')
            ->assertJsonPath('data.shipmentDetails.pallets.0.palletNo', '143')
            ->assertJsonPath('data.shipmentDetails.pallets.1.bags', 40)
            ->assertJsonPath('data.shipmentDetails.pallets.1.netWeightKg', 1000.5)
            ->assertJsonPath('data.shipmentDetails.vessel', null)
            ->assertJsonPath('data.canEditPacking', true)
            ->assertJsonPath('data.courier', 'JNE');
        $this->assertNull($order->histories()->where('to_status', 'shipped')->first()->meta['packing'] ?? null);

        // Diubah kemudian (delivered), termasuk teks marks/kontainer/segel.
        $this->actingAs($admin)->postJson($statusUrl, ['status' => 'delivered'])->assertOk();
        $this->actingAs($admin)->putJson($packingUrl, [
            'pallets' => [['palletNo' => '247', 'batchNo' => '1771026', 'bags' => 40, 'netWeightKg' => 1000]],
            'marks' => "247\r\nCYCLIZED RUBBER\nMADE IN INDONESIA", 'containerNo' => 'ATLU0010042 / 20\'GP', 'sealNo' => 'FEDERATEDC43709',
        ])->assertOk()
            ->assertJsonCount(1, 'data.shipmentDetails.pallets')
            ->assertJsonPath('data.shipmentDetails.marks', "247\nCYCLIZED RUBBER\nMADE IN INDONESIA")
            ->assertJsonPath('data.shipmentDetails.containerNo', 'ATLU0010042 / 20\'GP');
        $this->assertDatabaseHas('audit_logs', ['user_id' => $admin->id, 'action' => 'PUT api/v1/admin/orders/{order}/packing']);

        // Body kosong = rincian dihapus; shipmentDetails null lagi untuk order darat.
        $this->actingAs($admin)->putJson($packingUrl, [])->assertOk()->assertJsonPath('data.shipmentDetails', null);

        // Customer melihat PO dan rincian di detail order miliknya.
        $this->actingAs($this->buyer)->getJson('/api/v1/customer/orders/'.$order->number)->assertOk()
            ->assertJsonPath('data.poNumber', 'IKN.PPN/PRPNE/L/004/X/2025')->assertJsonPath('data.canEditPacking', true);
    }

    public function test_port_orders_keep_vessel_data_when_pallets_change(): void
    {
        Mail::fake();
        $this->setUpCommerce();
        $this->setUpExport();
        $category = $this->makeCategory(['slug' => 'resiprene'] + CatalogSeeder::INVOICE_DOCUMENTS['resiprene']);
        $product = $this->makeProduct(['slug' => 'resiprene-35', 'price_usd' => '8.30', 'unit' => 'kg'], 1000, $category);
        $order = app(CheckoutService::class)->place($this->exporter, $this->exportCheckoutPayload($product, 1000, ['poNumber' => 'Z26BB544']));
        $admin = $this->adminWith(['orders']);
        $payments = app(PaymentService::class);
        $payments->accept($payments->uploadProof($order, $this->proofFile(), null, $this->exporter), $admin);

        $this->actingAs($admin)->postJson('/api/v1/admin/orders/'.$order->number.'/status', ['status' => 'processing'])->assertOk();
        $this->actingAs($admin)->postJson('/api/v1/admin/orders/'.$order->number.'/status', [
            'status' => 'shipped', 'vesselName' => 'INTAN DAYA 722', 'voyage' => 'V.21W26', 'blNumber' => 'BL-1', 'blDate' => '2026-11-22',
            'pallets' => [['palletNo' => '247', 'batchNo' => '1771026', 'bags' => 40, 'netWeightKg' => 1000]], 'containerNo' => "ATLU0010042 / 20'GP", 'sealNo' => 'FEDERATEDC43709',
        ])->assertOk()
            ->assertJsonPath('data.shipmentDetails.vessel', 'INTAN DAYA 722')
            ->assertJsonPath('data.shipmentDetails.pallets.0.batchNo', '1771026')
            ->assertJsonPath('data.shipmentDetails.sealNo', 'FEDERATEDC43709')
            ->assertJsonPath('data.poNumber', 'Z26BB544');

        $this->actingAs($admin)->putJson('/api/v1/admin/orders/'.$order->number.'/packing', ['marks' => 'CMS-BKK'])->assertOk()
            ->assertJsonPath('data.shipmentDetails.vessel', 'INTAN DAYA 722')
            ->assertJsonPath('data.shipmentDetails.blNumber', 'BL-1')
            ->assertJsonPath('data.shipmentDetails.pallets', [])
            ->assertJsonPath('data.shipmentDetails.marks', 'CMS-BKK');
    }

    public function test_order_carries_invoice_profile_of_its_category_and_item_hs_code(): void
    {
        $order = $this->paidOrder();
        $kop = $this->makeMedia('invoice-header-resiprene.png', 'invoice');
        $order->category->update(['invoice_header_media_id' => $kop->id]);
        $admin = $this->adminWith(['orders']);
        $this->commerceSettings(['invoiceSignerName' => 'Penanda Umum', 'invoiceSignerTitle' => 'Direktur']);

        $this->actingAs($admin)->getJson('/api/v1/admin/orders/'.$order->number)->assertOk()
            ->assertJsonPath('data.invoiceProfile.style', 'contract')
            ->assertJsonPath('data.invoiceProfile.signerName', 'V.T. Moses Situmorang')
            ->assertJsonPath('data.invoiceProfile.signerTitle', 'Plt. Direktur')
            ->assertJsonPath('data.invoiceProfile.headerImage.id', $kop->id)
            ->assertJsonPath('data.invoiceProfile.footerImage', null)
            ->assertJsonPath('data.invoiceProfile.showFooter', false)
            ->assertJsonPath('data.items.0.hsCode', '39139090');

        // Barang karet: format SP, penanda tangan barang karet, kaki ditampilkan.
        $articles = $this->makeCategory(['slug' => 'rubber-articles'] + CatalogSeeder::INVOICE_DOCUMENTS['rubber-articles']);
        $egrek = $this->makeProduct(['slug' => 'sarung-egrek'], 50, $articles);
        $local = $this->placeOrder($egrek, 1);
        $this->actingAs($this->buyer)->getJson('/api/v1/customer/orders/'.$local->number)->assertOk()
            ->assertJsonPath('data.invoiceProfile.style', 'sp')
            ->assertJsonPath('data.invoiceProfile.signerName', 'Amalia Nasution')
            ->assertJsonPath('data.invoiceProfile.signerTitle', 'SEVP Operation')
            ->assertJsonPath('data.invoiceProfile.showFooter', true)
            ->assertJsonPath('data.items.0.hsCode', null);

        // Kategori tanpa penanda tangan dan order tanpa kategori: penanda tangan dari pengaturan checkout.
        $plain = $this->makeProduct([], 50, $this->makeCategory(['slug' => 'polos']));
        $orphan = $this->placeOrder($plain, 1);
        $this->actingAs($this->buyer)->getJson('/api/v1/customer/orders/'.$orphan->number)->assertOk()
            ->assertJsonPath('data.invoiceProfile.signerName', 'Penanda Umum')->assertJsonPath('data.invoiceProfile.style', 'sp');
        $orphan->forceFill(['category_id' => null])->save();
        $this->actingAs($this->buyer)->getJson('/api/v1/customer/orders/'.$orphan->number)->assertOk()
            ->assertJsonPath('data.invoiceProfile.signerTitle', 'Direktur')->assertJsonPath('data.invoiceProfile.headerImage', null);

        // HS code produk lewat admin (opsional, angka + titik/spasi).
        $products = $this->adminWith(['products']);
        $this->actingAs($products)->getJson('/api/v1/admin/products/'.$plain->id)->assertOk()->assertJsonPath('data.hsCode', null);
        $this->assertSame('39139090', Category::where('slug', 'resiprene')->first()->products()->first()->hs_code);
    }
}
