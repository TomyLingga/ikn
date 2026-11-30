<?php

namespace Tests\Feature\Requests;

use App\Mail\Requests\OfferResponseAdmin;
use App\Mail\Requests\OfferUpdate;
use App\Mail\Requests\RequestReceived;
use App\Models\Product;
use App\Models\QuoteRequest;
use App\Models\RfqOffer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\Support\CommerceFixtures;
use Tests\TestCase;

/**
 * Regression (2026-11-30): request/offer emails are queued (ShouldQueue). With the offer's quoteRequest pointing back to
 * a request that has its offers loaded, serializing the mailable recursed until PHP crashed (php -S died on "accept
 * counter"). The PIC recipient was also passed as ['email' => .., 'name' => ..], which mail reads as two addresses.
 */
class RequestMailQueueTest extends TestCase
{
    use CommerceFixtures, RefreshDatabase;

    private User $admin;

    private Product $rubber;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpCommerce();
        $this->admin = $this->adminWith(['orders']);
        $this->rubber = $this->makeProduct(['slug' => 'resiprene-35', 'price' => 185000, 'unit' => 'kg'], 1000, $this->makeCategory(['slug' => 'karet-sintetis']));
    }

    private function rfqWithOffer(): array
    {
        $rfq = QuoteRequest::create([
            'number' => 'RFQ-'.now()->format('Ym').'-0901', 'status' => QuoteRequest::STATUS_NEW, 'user_id' => null,
            'locale' => 'id', 'company_name' => 'PT Uji Antrean', 'business_type' => 'manufacturer',
            'company_address' => ['countryCode' => 'ID', 'addressLine' => 'Jl. A'], 'pic_name' => 'Rina Wulandari', 'pic_phone' => '0811',
            'pic_email' => 'rina@contoh.co.id', 'tracking_token' => Str::random(48),
        ]);
        $rfq->items()->create(['product_id' => $this->rubber->id, 'product_slug' => $this->rubber->slug, 'product_name' => $this->rubber->name, 'quantity' => 100, 'unit' => 'kg']);

        Mail::fake();
        $this->actingAs($this->admin)->postJson('/api/v1/admin/quote-requests/'.$rfq->number.'/offers', [
            'currency' => 'IDR', 'lines' => [['productId' => $this->rubber->id, 'qty' => 100, 'unitPrice' => 150000]],
        ])->assertCreated();

        $offer = RfqOffer::where('quote_request_id', $rfq->id)->firstOrFail();
        // the shape the services produce: request with offers loaded, offer pointing back to that request
        $rfq->load('offers', 'items');
        $offer->setRelation('quoteRequest', $rfq)->load('lines');

        return [$rfq, $offer];
    }

    public function test_offer_mails_serialize_without_relation_cycles(): void
    {
        [$rfq, $offer] = $this->rfqWithOffer();

        foreach ([new OfferUpdate($rfq, $offer, 'sent'), new OfferResponseAdmin($rfq, $offer, 'accepted', $this->admin), new RequestReceived($rfq)] as $mail) {
            $payload = serialize($mail); // crashed the PHP process before the fix
            $this->assertLessThan(20000, strlen($payload), get_class($mail).' payload should only hold model identifiers');
            $this->assertInstanceOf(get_class($mail), unserialize($payload));
            $this->assertSame([], $mail->request->getRelations());
        }
    }

    public function test_offer_mail_goes_to_one_pic_address_with_name(): void
    {
        [$rfq] = $this->rfqWithOffer();

        Mail::assertQueued(OfferUpdate::class, function (OfferUpdate $mail) use ($rfq) {
            return $mail->to === [['name' => $rfq->pic_name, 'address' => $rfq->pic_email]];
        });
    }
}
