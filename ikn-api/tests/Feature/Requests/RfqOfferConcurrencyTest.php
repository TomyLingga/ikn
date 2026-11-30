<?php

namespace Tests\Feature\Requests;

use App\Models\Order;
use App\Models\QuoteRequest;
use App\Models\RfqOffer;
use App\Services\Commerce\CheckoutService;
use App\Services\Commerce\RfqOfferService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\Support\CommerceFixtures;
use Tests\TestCase;

/**
 * Konkurensi penawaran harga RFQ (ASUMSI A-106) dengan dua koneksi Postgres. Data harus ter-commit agar koneksi kedua
 * melihatnya, jadi kelas ini tidak membungkus test dalam transaksi dan mengosongkan DB uji lewat migrate:fresh sesudahnya.
 * Koneksi pertama memegang kunci (checkout / terima penawaran) di dalam transaksi; koneksi kedua mencoba mengunci baris
 * yang sama dengan NOWAIT dan harus gagal (55P03), artinya aksi kedua menunggu lalu melihat status terbaru.
 */
class RfqOfferConcurrencyTest extends TestCase
{
    use CommerceFixtures, RefreshDatabase;

    /** Tanpa transaksi pembungkus (lihat docblock kelas). */
    protected $connectionsToTransact = [];

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        config(['database.connections.pgsql_second' => config('database.connections.'.config('database.default'))]);
    }

    protected function tearDown(): void
    {
        DB::connection('pgsql_second')->disconnect();
        $this->artisan('migrate:fresh');
        parent::tearDown();
    }

    private function setUpOffer(): array
    {
        $this->setUpCommerce();
        $admin = $this->adminWith(['orders']);
        $product = $this->makeProduct(['slug' => 'resiprene-35', 'price' => 185000, 'unit' => 'kg'], 500);
        $rfq = QuoteRequest::create([
            'number' => 'RFQ-'.now()->format('Ym').'-0001', 'status' => 'new', 'user_id' => $this->buyer->id, 'locale' => 'id',
            'company_name' => 'Coating Solutions Co.', 'business_type' => 'manufacturer', 'company_address' => ['countryCode' => 'ID', 'addressLine' => 'Jl. A'],
            'pic_name' => 'Budi', 'pic_phone' => '0812', 'pic_email' => $this->buyer->email, 'tracking_token' => Str::random(48),
        ]);
        $offer = app(RfqOfferService::class)->adminPropose($rfq, $admin, [['productId' => $product->id, 'qty' => 50, 'unitPrice' => 150000]]);

        return [$rfq, $offer, $admin];
    }

    private function assertLockedElsewhere(string $table, int $id): void
    {
        try {
            DB::connection('pgsql_second')->select("SELECT id FROM {$table} WHERE id = ? FOR UPDATE NOWAIT", [$id]);
            $this->fail("Row {$table}#{$id} was not locked by the first connection.");
        } catch (QueryException $e) {
            $this->assertSame('55P03', (string) $e->getCode());
        }
    }

    public function test_concurrent_accept_and_checkout_are_serialized(): void
    {
        [$rfq, $offer, $admin] = $this->setUpOffer();
        $service = app(RfqOfferService::class);

        // Customer menerima di koneksi pertama (transaksi terbuka): RFQ dan penawaran terkunci untuk koneksi lain.
        DB::beginTransaction();
        $service->customerAccept($rfq, $offer, $this->buyer);
        $this->assertLockedElsewhere('quote_requests', $rfq->id);
        $this->assertLockedElsewhere('rfq_offers', $offer->id);
        DB::commit();

        // Penerimaan kedua (mis. tab lain) melihat status terbaru: basi.
        try {
            $service->customerAccept($rfq, $offer, $this->buyer);
            $this->fail('Second accept should be rejected.');
        } catch (\App\Exceptions\ApiException $e) {
            $this->assertSame('OFFER_STALE', $e->errorCode);
        }

        // Checkout di koneksi pertama memegang kunci RFQ + penawaran sampai commit.
        $payload = [
            'rfqOfferId' => $offer->id, 'addressId' => $this->buyerAddress->id, 'shippingRateId' => $this->rate->id,
            'paymentMethodCode' => $this->manualTransfer->code, 'bankAccountId' => $this->bank->id,
        ];
        DB::beginTransaction();
        app(RfqOfferService::class)->lockForCheckout($this->buyer, $offer->id);
        $this->assertLockedElsewhere('rfq_offers', $offer->id);
        DB::rollBack();

        $order = app(CheckoutService::class)->place($this->buyer, $payload, 'concurrent-1');
        $this->assertSame($offer->id, $order->rfq_offer_id);
        try {
            app(CheckoutService::class)->place($this->buyer, $payload, 'concurrent-2');
            $this->fail('Second checkout should be rejected.');
        } catch (\App\Exceptions\ApiException $e) {
            $this->assertSame(409, $e->status);
        }
        $this->assertSame(1, Order::count());
        $this->assertSame(RfqOffer::STATUS_ORDERED, $offer->fresh()->status);
    }
}
