<?php

namespace Tests\Feature\Requests;

use App\Models\Order;
use App\Models\QuoteRequest;
use App\Models\RfqOffer;
use Database\Seeders\CatalogSeeder;
use Database\Seeders\CommerceConfigSeeder;
use Database\Seeders\CustomerSeeder;
use Database\Seeders\DeliveryTermSeeder;
use Database\Seeders\FactoryLocationSeeder;
use Database\Seeders\PaymentTermSeeder;
use Database\Seeders\RequestDemoSeeder;
use Database\Seeders\RfqOfferDemoSeeder;
use Database\Seeders\UserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

// Seeder demo penawaran harga RFQ (ASUMSI A-106): satu negosiasi (giliran admin) dan satu order dari penawaran, idempoten.
class RfqOfferSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_offer_demo_seeder_creates_negotiation_and_order_once(): void
    {
        Storage::fake('public');
        Storage::fake('private');
        $seeders = [UserSeeder::class, CustomerSeeder::class, FactoryLocationSeeder::class, CatalogSeeder::class, CommerceConfigSeeder::class, DeliveryTermSeeder::class,
            PaymentTermSeeder::class, RequestDemoSeeder::class, RfqOfferDemoSeeder::class, RfqOfferDemoSeeder::class];
        foreach ($seeders as $seeder) {
            $this->seed($seeder);
        }

        $this->assertSame(3, RfqOffer::count());
        $this->assertEqualsCanonicalizing(['countered', 'proposed', 'ordered'], RfqOffer::pluck('status')->all());
        $negotiation = RfqOffer::where('status', 'proposed')->firstOrFail();
        $this->assertSame('customer', $negotiation->proposed_by);
        $this->assertSame('in_progress', $negotiation->quoteRequest->status);

        $order = Order::whereNotNull('rfq_offer_id')->firstOrFail();
        $this->assertSame('pending_payment', $order->status);
        $this->assertSame('loco', $order->delivery_term);
        $this->assertSame('ordered', QuoteRequest::findOrFail(RfqOffer::findOrFail($order->rfq_offer_id)->quote_request_id)->status);
        $this->assertSame(1, Order::whereNotNull('rfq_offer_id')->count());
    }
}
