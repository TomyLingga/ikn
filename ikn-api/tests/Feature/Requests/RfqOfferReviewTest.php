<?php

namespace Tests\Feature\Requests;

use App\Models\Order;
use App\Models\Product;
use App\Models\QuoteRequest;
use App\Models\RfqOffer;
use App\Models\User;
use App\Services\Requests\QuoteRequestService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\Support\CommerceFixtures;
use Tests\TestCase;

/**
 * Review 2026-11-30: penawaran akun lain tidak boleh membocorkan email PIC (id penawaran berurutan) dan tidak boleh
 * dikunci FOR UPDATE oleh akun yang bukan pemiliknya; ubah status manual RFQ memakai baris terkunci; badge RFQ
 * menghitung RFQ yang menunggu admin.
 */
class RfqOfferReviewTest extends TestCase
{
    use CommerceFixtures, RefreshDatabase;

    private User $admin;

    private Product $rubber;

    public function actingAs($user, $guard = null)
    {
        $this->app['auth']->forgetGuards();

        return parent::actingAs($user, $guard);
    }

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->setUpCommerce();
        $this->admin = $this->adminWith(['orders']);
        $this->rubber = $this->makeProduct(['slug' => 'resiprene-35', 'price' => 185000, 'unit' => 'kg'], 1000, $this->makeCategory(['slug' => 'karet-sintetis']));
    }

    private function rfq(?User $owner, string $email, string $suffix): QuoteRequest
    {
        $rfq = QuoteRequest::create([
            'number' => 'RFQ-'.now()->format('Ym').'-'.$suffix, 'status' => QuoteRequest::STATUS_NEW, 'user_id' => $owner?->id,
            'locale' => 'id', 'company_name' => 'PT Rahasia', 'business_type' => 'manufacturer',
            'company_address' => ['countryCode' => 'ID', 'addressLine' => 'Jl. A'], 'pic_name' => 'Rina', 'pic_phone' => '0811',
            'pic_email' => $email, 'tracking_token' => Str::random(48),
        ]);
        $rfq->items()->create(['product_id' => $this->rubber->id, 'product_slug' => $this->rubber->slug, 'product_name' => $this->rubber->name, 'quantity' => 100, 'unit' => 'kg']);

        return $rfq;
    }

    private function propose(QuoteRequest $rfq): RfqOffer
    {
        $response = $this->actingAs($this->admin)->postJson('/api/v1/admin/quote-requests/'.$rfq->number.'/offers', [
            'currency' => 'IDR', 'lines' => [['productId' => $this->rubber->id, 'qty' => 100, 'unitPrice' => 150000]],
        ])->assertCreated();

        return RfqOffer::findOrFail($response->json('data.activeOffer.id'));
    }

    private function checkoutBody(RfqOffer $offer): array
    {
        return [
            'rfqOfferId' => $offer->id, 'addressId' => $this->buyerAddress->id, 'shippingRateId' => $this->rate->id,
            'paymentMethodCode' => $this->manualTransfer->code, 'bankAccountId' => $this->bank->id,
        ];
    }

    public function test_checkout_of_another_customers_offer_is_404_without_the_pic_email(): void
    {
        $owner = $this->customer(['email' => 'pemilik@rahasia.co.id']);
        $rfq = $this->rfq($owner, 'pemilik@rahasia.co.id', '0701');
        $offer = $this->propose($rfq);
        $this->actingAs($owner)->postJson('/api/v1/customer/requests/'.$rfq->number.'/offers/'.$offer->id.'/accept')->assertOk();

        // Budi (CommerceFixtures) menebak id penawaran milik akun lain.
        $response = $this->actingAs($this->buyer)->withHeaders(['Idempotency-Key' => 'idor-1'])
            ->postJson('/api/v1/customer/orders', $this->checkoutBody($offer));
        $response->assertNotFound();
        $this->assertStringNotContainsString('pemilik@rahasia.co.id', $response->getContent());
        $this->assertNotSame('OFFER_EMAIL_MISMATCH', $response->json('code'));

        $preview = $this->actingAs($this->buyer)->postJson('/api/v1/cart/quote', $this->checkoutBody($offer))->assertNotFound();
        $this->assertStringNotContainsString('pemilik@rahasia.co.id', $preview->getContent());

        $this->assertSame(0, Order::count());
        $this->assertSame('accepted', $offer->fresh()->status);
    }

    public function test_guest_offer_is_404_for_an_account_with_another_email(): void
    {
        $rfq = $this->rfq(null, 'tamu@rahasia.co.id', '0702');
        $offer = $this->propose($rfq);

        foreach (['accept', 'reject', 'counter'] as $action) {
            $response = $this->actingAs($this->buyer)->postJson('/api/v1/customer/requests/'.$rfq->number.'/offers/'.$offer->id.'/'.$action, [
                'reason' => 'x', 'lines' => [['lineId' => 1, 'unitPrice' => 1]],
            ]);
            $response->assertNotFound();
            $this->assertStringNotContainsString('tamu@rahasia.co.id', $response->getContent());
        }
        $response = $this->actingAs($this->buyer)->postJson('/api/v1/customer/orders', $this->checkoutBody($offer))->assertNotFound();
        $this->assertStringNotContainsString('tamu@rahasia.co.id', $response->getContent());
        $this->assertNull($rfq->fresh()->user_id);
    }

    public function test_owner_whose_account_email_changed_still_sees_the_pic_email(): void
    {
        $owner = $this->customer(['email' => 'lama@rahasia.co.id']);
        $rfq = $this->rfq($owner, 'lama@rahasia.co.id', '0703');
        $offer = $this->propose($rfq);
        $owner->forceFill(['email' => 'baru@rahasia.co.id'])->save();

        $this->actingAs($owner->fresh())->postJson('/api/v1/customer/requests/'.$rfq->number.'/offers/'.$offer->id.'/accept')
            ->assertStatus(403)->assertJsonPath('code', 'OFFER_EMAIL_MISMATCH')->assertJsonPath('meta.email', 'lama@rahasia.co.id');
    }

    public function test_manual_status_change_checks_the_locked_row_not_a_stale_model(): void
    {
        $rfq = $this->rfq($this->buyer, $this->buyer->email, '0704');
        $stale = QuoteRequest::findOrFail($rfq->id); // dibaca admin A saat masih new
        $this->assertContains('in_progress', $stale->manualTransitions());

        // Admin B mengirim penawaran: RFQ kini quoted dengan putaran terbuka.
        $offer = $this->propose($rfq);
        $this->assertSame('quoted', $rfq->fresh()->status);

        // Admin A memakai model basi: tetap ditolak karena daftar manual dihitung dari baris terkunci.
        try {
            app(QuoteRequestService::class)->manualTransition($stale, 'in_progress', $this->admin, 'basi');
            $this->fail('Expected INVALID_TRANSITION');
        } catch (\App\Exceptions\ApiException $e) {
            $this->assertSame('INVALID_TRANSITION', $e->errorCode);
            $this->assertSame(['closed', 'cancelled'], $e->meta['allowed']);
        }
        $this->assertSame('quoted', $rfq->fresh()->status);
        $this->assertSame('proposed', $offer->fresh()->status);

        // Lewat HTTP sama: quoted → in_progress 409 dengan daftar yang boleh; tutup tetap bisa.
        $this->actingAs($this->admin)->putJson('/api/v1/admin/quote-requests/'.$rfq->number.'/status', ['status' => 'in_progress'])
            ->assertStatus(409)->assertJsonPath('code', 'INVALID_TRANSITION')->assertJsonPath('meta.allowed', ['closed', 'cancelled']);
        $this->actingAs($this->admin)->putJson('/api/v1/admin/quote-requests/'.$rfq->number.'/status', ['status' => 'closed'])
            ->assertOk()->assertJsonPath('data.status', 'closed');
    }

    public function test_rfq_badge_counts_requests_waiting_for_admin(): void
    {
        $badge = fn () => $this->actingAs($this->admin)->getJson('/api/v1/admin/badges')->assertOk()->json('data.quoteRequests');

        $new = $this->rfq($this->buyer, $this->buyer->email, '0710');
        $this->assertSame(1, $badge());

        // Diproses tanpa penawaran: masih giliran admin.
        $noRound = $this->rfq($this->buyer, $this->buyer->email, '0711');
        $this->actingAs($this->admin)->putJson('/api/v1/admin/quote-requests/'.$noRound->number.'/status', ['status' => 'in_progress'])->assertOk();
        $this->assertSame(2, $badge());

        // Penawaran terkirim (quoted): giliran customer, tidak dihitung.
        $countered = $this->rfq($this->buyer, $this->buyer->email, '0712');
        $offer = $this->propose($countered);
        $rejected = $this->rfq($this->buyer, $this->buyer->email, '0713');
        $toReject = $this->propose($rejected);
        $accepted = $this->rfq($this->buyer, $this->buyer->email, '0714');
        $toAccept = $this->propose($accepted);
        $expired = $this->rfq($this->buyer, $this->buyer->email, '0715');
        $toExpire = $this->propose($expired);
        $this->assertSame(2, $badge());

        // Customer membalas harga / menolak: kembali in_progress, dihitung. Diterima: menunggu checkout, tidak.
        $line = $offer->lines()->first();
        $this->actingAs($this->buyer)->postJson('/api/v1/customer/requests/'.$countered->number.'/offers/'.$offer->id.'/counter', [
            'lines' => [['lineId' => $line->id, 'unitPrice' => 140000]],
        ])->assertOk();
        $this->actingAs($this->buyer)->postJson('/api/v1/customer/requests/'.$rejected->number.'/offers/'.$toReject->id.'/reject', ['reason' => 'Mahal'])->assertOk();
        $this->actingAs($this->buyer)->postJson('/api/v1/customer/requests/'.$accepted->number.'/offers/'.$toAccept->id.'/accept')->assertOk();
        $this->assertSame(4, $badge());

        // Kedaluwarsa (scheduler): RFQ kembali in_progress, dihitung.
        $toExpire->forceFill(['valid_until' => now()->subMinute()])->save();
        $this->artisan('rfq:offers-expire')->assertExitCode(0);
        $this->assertSame('in_progress', $expired->fresh()->status);
        $this->assertSame(5, $badge());

        // Admin menawar ulang yang ditolak: giliran customer lagi.
        $this->propose($rejected);
        $this->assertSame(4, $badge());
        $this->assertSame(4, QuoteRequest::query()->needsAdminAction()->count());
        $this->assertEqualsCanonicalizing(
            [$new->id, $noRound->id, $countered->id, $expired->id],
            QuoteRequest::query()->needsAdminAction()->pluck('id')->all()
        );
    }
}
