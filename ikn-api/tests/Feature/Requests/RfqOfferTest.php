<?php

namespace Tests\Feature\Requests;

use App\Mail\Requests\OfferResponseAdmin;
use App\Mail\Requests\OfferUpdate;
use App\Mail\Requests\RequestStatusChanged;
use App\Models\Category;
use App\Models\Order;
use App\Models\Product;
use App\Models\QuoteRequest;
use App\Models\RfqOffer;
use App\Models\StockMovement;
use App\Models\User;
use App\Models\UserNotification;
use App\Services\Commerce\CheckoutService;
use App\Services\Commerce\RfqOfferService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\MailManager;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\Support\CommerceFixtures;
use Tests\TestCase;

/**
 * Penawaran harga dari RFQ (ASUMSI A-106): admin menawar, customer menerima/menolak/membalas, admin memperpanjang atau
 * menerima balasan, checkout dengan harga terkunci menjadi order biasa (invoice, stok, laporan), kedaluwarsa terjadwal.
 */
class RfqOfferTest extends TestCase
{
    use CommerceFixtures, RefreshDatabase;

    private User $admin;

    private Product $rubber;

    private Product $quoteOnly;

    private Product $otherCategory;

    /** Ganti pengguna di tengah test: guard sanctum menyimpan pengguna sebelumnya, jadi dilupakan dulu. */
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
        $category = $this->makeCategory(['slug' => 'karet-sintetis']);
        $this->rubber = $this->makeProduct(['slug' => 'resiprene-35', 'price' => 185000, 'price_usd' => '12.50', 'unit' => 'kg', 'moq' => 25], 1000, $category);
        $this->quoteOnly = $this->makeProduct(['slug' => 'resiprene-khusus', 'price_mode' => Product::PRICE_MODE_QUOTE, 'price' => null, 'unit' => 'kg'], 0, $category);
        $this->otherCategory = $this->makeProduct(['slug' => 'sarung-egrek', 'price' => 25000], 50, $this->makeCategory(['slug' => 'barang-karet']));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function rfq(?User $owner = null, array $attributes = []): QuoteRequest
    {
        $owner = $owner ?? $this->buyer;
        static $seq = 0;
        $seq++;
        $rfq = QuoteRequest::create(array_merge([
            'number' => sprintf('RFQ-%s-%04d', now()->format('Ym'), $seq),
            'status' => QuoteRequest::STATUS_NEW,
            'user_id' => $owner->id,
            'locale' => 'id',
            'company_name' => 'Coating Solutions Co.',
            'business_type' => 'manufacturer',
            'company_address' => ['countryCode' => 'ID', 'province' => 'DKI Jakarta', 'city' => 'Jakarta Selatan', 'addressLine' => 'Jl. Contoh 1'],
            'pic_name' => $owner->name,
            'pic_phone' => '081234567890',
            'pic_email' => $owner->email,
            'tracking_token' => Str::random(48),
        ], $attributes));
        $rfq->items()->create(['product_id' => $this->rubber->id, 'product_slug' => $this->rubber->slug, 'product_name' => $this->rubber->name, 'quantity' => 100, 'unit' => 'kg']);

        return $rfq;
    }

    private function lines(array $override = []): array
    {
        return $override ?: [
            ['productId' => $this->rubber->id, 'qty' => 100, 'unitPrice' => 150000, 'note' => 'Bale 35 kg'],
            ['productId' => $this->quoteOnly->id, 'qty' => 5, 'unitPrice' => 220000],
        ];
    }

    private function adminUrl(QuoteRequest $rfq, string $suffix = ''): string
    {
        return '/api/v1/admin/quote-requests/'.$rfq->number.'/offers'.$suffix;
    }

    private function customerUrl(QuoteRequest $rfq, int $offerId, string $action): string
    {
        return '/api/v1/customer/requests/'.$rfq->number.'/offers/'.$offerId.'/'.$action;
    }

    private function propose(QuoteRequest $rfq, array $body = []): RfqOffer
    {
        $response = $this->actingAs($this->admin)->postJson($this->adminUrl($rfq), $body + ['lines' => $this->lines()])->assertCreated();

        return RfqOffer::findOrFail($response->json('data.activeOffer.id'));
    }

    private function acceptedOffer(?QuoteRequest $rfq = null): RfqOffer
    {
        $rfq = $rfq ?? $this->rfq();
        $offer = $this->propose($rfq);
        $this->actingAs($this->buyer)->postJson($this->customerUrl($rfq, $offer->id, 'accept'))->assertOk();

        return $offer->fresh();
    }

    private function offerCheckout(RfqOffer $offer, array $overrides = []): array
    {
        return array_merge([
            'rfqOfferId' => $offer->id,
            'addressId' => $this->buyerAddress->id,
            'shippingRateId' => $this->rate->id,
            'paymentMethodCode' => $this->manualTransfer->code,
            'bankAccountId' => $this->bank->id,
        ], $overrides);
    }

    public function test_admin_proposes_offer_and_customer_is_notified(): void
    {
        $rfq = $this->rfq();

        $response = $this->actingAs($this->admin)->postJson($this->adminUrl($rfq), ['lines' => $this->lines(), 'note' => 'Harga loco Medan'])->assertCreated();
        $response->assertJsonPath('data.status', 'quoted')
            ->assertJsonPath('data.activeOffer.round', 1)
            ->assertJsonPath('data.activeOffer.currency', 'IDR')
            ->assertJsonPath('data.activeOffer.status', 'proposed')
            ->assertJsonPath('data.activeOffer.proposedBy', 'admin')
            ->assertJsonPath('data.activeOffer.subtotal', 100 * 150000 + 5 * 220000)
            ->assertJsonPath('data.activeOffer.lines.0.unitPrice', 150000)
            ->assertJsonPath('data.activeOffer.lines.0.note', 'Bale 35 kg')
            ->assertJsonPath('data.activeOffer.createdBy.id', $this->admin->id)
            ->assertJsonPath('data.offerDefaults.currency', 'IDR')
            ->assertJsonPath('data.offerDefaults.currencyLocked', true)
            ->assertJsonPath('data.offerDefaults.validDays', 14)
            ->assertJsonPath('data.offerDefaults.lines.0.productId', $this->rubber->id)
            ->assertJsonPath('data.offerDefaults.lines.0.unitPrice', 185000)
            ->assertJsonPath('data.allowedTransitions', ['closed', 'cancelled']);
        $offer = RfqOffer::firstOrFail();
        $this->assertTrue($offer->valid_until->between(now()->addDays(14)->subMinute(), now()->addDays(14)->addMinute()));
        $this->assertSame('quoted', $rfq->histories()->latest('id')->first()->to_status);

        Mail::assertQueued(OfferUpdate::class, fn ($mail) => $mail->hasTo($this->buyer->email) && $mail->event === 'sent');
        Mail::assertNotQueued(RequestStatusChanged::class);
        $this->assertSame(1, UserNotification::where('user_id', $this->buyer->id)->where('type', 'request.offer_sent')->count());

        // Portal pemohon: penawaran + hak menjawab; tanpa nama admin.
        $this->actingAs($this->buyer)->getJson('/api/v1/customer/requests/'.$rfq->number)->assertOk()
            ->assertJsonPath('data.activeOffer.id', $offer->id)
            ->assertJsonPath('data.activeOffer.createdBy', null)
            ->assertJsonPath('data.offerAccess.canRespond', true);

        // Email penawaran dirender (bahasa pemohon) dengan baris dan tautan.
        $this->app->instance('mailer', (new MailManager($this->app))->mailer());
        $html = (new OfferUpdate($rfq->fresh(), $offer, 'sent'))->render();
        $this->assertStringContainsString('Rp 150.000', $html);
        $this->assertStringContainsString('permintaan?token='.$rfq->tracking_token, $html);
    }

    public function test_offer_must_stay_in_one_category_and_products_must_exist(): void
    {
        $rfq = $this->rfq();
        $this->actingAs($this->admin)->postJson($this->adminUrl($rfq), ['lines' => [
            ['productId' => $this->rubber->id, 'qty' => 10, 'unitPrice' => 1000],
            ['productId' => $this->otherCategory->id, 'qty' => 10, 'unitPrice' => 1000],
        ]])->assertStatus(422)->assertJsonPath('code', 'MIXED_CATEGORIES')->assertJsonCount(2, 'meta.categories');

        $this->actingAs($this->admin)->postJson($this->adminUrl($rfq), ['lines' => [['productId' => 999999, 'qty' => 1, 'unitPrice' => 1000]]])
            ->assertStatus(422)->assertJsonValidationErrors(['lines.0.productId']);
        $this->actingAs($this->admin)->postJson($this->adminUrl($rfq), ['lines' => [
            ['productId' => $this->rubber->id, 'qty' => 1, 'unitPrice' => 1000],
            ['productId' => $this->rubber->id, 'qty' => 2, 'unitPrice' => 1000],
        ]])->assertStatus(422)->assertJsonValidationErrors(['lines.1.productId']);
        $this->actingAs($this->admin)->postJson($this->adminUrl($rfq), ['lines' => [['productId' => $this->rubber->id, 'qty' => 0, 'unitPrice' => 0]]])
            ->assertStatus(422)->assertJsonValidationErrors(['lines.0.qty', 'lines.0.unitPrice']);
        // Masa berlaku: masa lalu dan lewat batas setting.
        $this->actingAs($this->admin)->postJson($this->adminUrl($rfq), ['lines' => $this->lines(), 'validUntil' => now()->subDay()->toDateString()])
            ->assertStatus(422)->assertJsonValidationErrors(['validUntil']);
        $this->actingAs($this->admin)->postJson($this->adminUrl($rfq), ['lines' => $this->lines(), 'validUntil' => now()->addDays(61)->toDateString()])
            ->assertStatus(422)->assertJsonValidationErrors(['validUntil']);
        // Mata uang mengikuti akun customer yang tertaut.
        $this->actingAs($this->admin)->postJson($this->adminUrl($rfq), ['lines' => $this->lines(), 'currency' => 'USD'])
            ->assertStatus(422)->assertJsonValidationErrors(['currency']);
        $this->assertSame(0, RfqOffer::count());

        // Admin tanpa modul orders ditolak.
        $this->actingAs($this->adminWith(['news']))->postJson($this->adminUrl($rfq), ['lines' => $this->lines()])->assertForbidden();
    }

    public function test_revise_supersedes_and_customer_counter_then_admin_accepts_counter(): void
    {
        $rfq = $this->rfq();
        $first = $this->propose($rfq);
        $second = $this->propose($rfq, ['lines' => [['productId' => $this->rubber->id, 'qty' => 100, 'unitPrice' => 160000]]]);
        $this->assertSame('superseded', $first->fresh()->status);
        $this->assertSame(2, $second->round);
        Mail::assertQueued(OfferUpdate::class, fn ($mail) => $mail->event === 'revised');

        // Menerima putaran lama = basi.
        $this->actingAs($this->buyer)->postJson($this->customerUrl($rfq, $first->id, 'accept'))->assertStatus(409)->assertJsonPath('code', 'OFFER_STALE');

        // Balasan tanpa perubahan harga ditolak; baris asing ditolak.
        $line = $second->lines()->first();
        $this->actingAs($this->buyer)->postJson($this->customerUrl($rfq, $second->id, 'counter'), ['lines' => [['lineId' => $line->id, 'unitPrice' => 160000]]])
            ->assertStatus(422)->assertJsonValidationErrors(['lines']);
        $this->actingAs($this->buyer)->postJson($this->customerUrl($rfq, $second->id, 'counter'), ['lines' => [['lineId' => 999999, 'unitPrice' => 1]]])
            ->assertStatus(422)->assertJsonValidationErrors(['lines.0.lineId']);

        $this->actingAs($this->buyer)->postJson($this->customerUrl($rfq, $second->id, 'counter'), ['lines' => [['lineId' => $line->id, 'unitPrice' => 150000]], 'note' => 'Volume besar'])
            ->assertOk()
            ->assertJsonPath('data.status', 'in_progress')
            ->assertJsonPath('data.activeOffer.round', 3)
            ->assertJsonPath('data.activeOffer.proposedBy', 'customer')
            ->assertJsonPath('data.activeOffer.lines.0.unitPrice', 150000)
            ->assertJsonPath('data.activeOffer.validUntil', null);
        $this->assertSame('countered', $second->fresh()->status);
        Mail::assertQueued(OfferResponseAdmin::class, fn ($mail) => $mail->hasTo($this->admin->email) && $mail->event === 'countered');
        $this->assertSame(1, UserNotification::where('user_id', $this->admin->id)->where('type', 'admin.rfq_offer_countered')->count());

        // Customer tidak bisa menerima balasannya sendiri; admin bisa.
        $counter = RfqOffer::where('round', 3)->firstOrFail();
        $this->actingAs($this->buyer)->postJson($this->customerUrl($rfq, $counter->id, 'accept'))->assertStatus(409)->assertJsonPath('code', 'OFFER_NOT_ALLOWED');
        $this->actingAs($this->admin)->postJson($this->adminUrl($rfq, '/'.$counter->id.'/accept'))->assertOk()
            ->assertJsonPath('data.status', 'accepted')
            ->assertJsonPath('data.activeOffer.status', 'accepted');
        $this->assertNotNull($counter->fresh()->valid_until);
        Mail::assertQueued(OfferUpdate::class, fn ($mail) => $mail->event === 'counter_accepted');
        // Menerima lagi = basi.
        $this->actingAs($this->admin)->postJson($this->adminUrl($rfq, '/'.$counter->id.'/accept'))->assertStatus(409)->assertJsonPath('code', 'OFFER_STALE');
    }

    public function test_customer_rejects_with_reason_and_admin_is_notified(): void
    {
        $rfq = $this->rfq();
        $offer = $this->propose($rfq);
        $this->actingAs($this->buyer)->postJson($this->customerUrl($rfq, $offer->id, 'reject'), [])->assertStatus(422)->assertJsonValidationErrors(['reason']);
        $this->actingAs($this->buyer)->postJson($this->customerUrl($rfq, $offer->id, 'reject'), ['reason' => 'Harga di atas anggaran'])->assertOk()
            ->assertJsonPath('data.status', 'in_progress')
            ->assertJsonPath('data.activeOffer', null)
            ->assertJsonPath('data.offers.0.status', 'rejected')
            ->assertJsonPath('data.offers.0.responseNote', 'Harga di atas anggaran');
        Mail::assertQueued(OfferResponseAdmin::class, fn ($mail) => $mail->event === 'rejected');
        $this->assertStringContainsString('Harga di atas anggaran', UserNotification::where('user_id', $this->admin->id)->where('type', 'admin.rfq_offer_rejected')->firstOrFail()->body['id']);
        // Sudah dijawab.
        $this->actingAs($this->buyer)->postJson($this->customerUrl($rfq, $offer->id, 'accept'))->assertStatus(409)->assertJsonPath('code', 'OFFER_STALE');
    }

    public function test_expired_offer_returns_409_and_admin_can_extend(): void
    {
        $rfq = $this->rfq();
        $offer = $this->propose($rfq, ['validUntil' => now()->addDays(3)->toDateString()]);
        Carbon::setTestNow(now()->addDays(5));

        $this->actingAs($this->buyer)->postJson($this->customerUrl($rfq, $offer->id, 'accept'))->assertStatus(409)->assertJsonPath('code', 'OFFER_EXPIRED');
        $this->assertSame('expired', $offer->fresh()->status);
        $this->assertSame('in_progress', $rfq->fresh()->status);
        Mail::assertQueued(OfferUpdate::class, fn ($mail) => $mail->event === 'expired');

        // Perpanjang: wajib tanggal, menghidupkan kembali sebagai proposed.
        $this->actingAs($this->admin)->putJson($this->adminUrl($rfq, '/'.$offer->id.'/extend'), [])->assertStatus(422)->assertJsonValidationErrors(['validUntil']);
        $this->actingAs($this->admin)->putJson($this->adminUrl($rfq, '/'.$offer->id.'/extend'), ['validUntil' => now()->addDays(7)->toDateString()])->assertOk()
            ->assertJsonPath('data.status', 'quoted')->assertJsonPath('data.activeOffer.status', 'proposed');
        Mail::assertQueued(OfferUpdate::class, fn ($mail) => $mail->event === 'extended');
        $this->actingAs($this->buyer)->postJson($this->customerUrl($rfq, $offer->id, 'accept'))->assertOk()->assertJsonPath('data.status', 'accepted');
        Mail::assertQueued(OfferResponseAdmin::class, fn ($mail) => $mail->event === 'accepted');
    }

    public function test_email_match_rule_for_guests_other_accounts_and_unverified_accounts(): void
    {
        $guestEmail = 'pembeli.baru@contoh.co.id';
        $rfq = QuoteRequest::create([
            'number' => 'RFQ-'.now()->format('Ym').'-0900', 'status' => 'new', 'user_id' => null, 'locale' => 'id', 'company_name' => 'PT Pembeli Baru',
            'business_type' => 'manufacturer', 'company_address' => ['countryCode' => 'ID', 'addressLine' => 'Jl. A'], 'pic_name' => 'Rina',
            'pic_phone' => '0811', 'pic_email' => $guestEmail, 'tracking_token' => Str::random(48),
        ]);
        // RFQ tamu tanpa akun: admin wajib memilih mata uang.
        $this->actingAs($this->admin)->postJson($this->adminUrl($rfq), ['lines' => $this->lines()])->assertStatus(422)->assertJsonValidationErrors(['currency']);
        $offer = $this->propose($rfq, ['currency' => 'IDR']);
        $this->assertSame('IDR', $offer->currency);
        $this->assertSame(0, UserNotification::where('type', 'request.offer_sent')->count()); // tamu: email saja
        Mail::assertQueued(OfferUpdate::class, fn ($mail) => $mail->hasTo($guestEmail));

        // Halaman lacak tamu: penawaran terlihat, menjawab butuh login dengan email itu.
        $this->app['auth']->forgetGuards();
        $this->postJson('/api/v1/requests/track', ['number' => $rfq->number, 'email' => $guestEmail])->assertOk()
            ->assertJsonPath('data.activeOffer.id', $offer->id)
            ->assertJsonPath('data.offerAccess.canRespond', false)
            ->assertJsonPath('data.offerAccess.reason', 'login_required')
            ->assertJsonPath('data.offerAccess.email', $guestEmail);
        $this->postJson($this->customerUrl($rfq, $offer->id, 'accept'))->assertUnauthorized();

        // Akun lain: 404 (nomor orang lain tidak bisa ditebak).
        $this->actingAs($this->buyer)->postJson($this->customerUrl($rfq, $offer->id, 'accept'))->assertNotFound();

        // Akun email sama tetapi belum verifikasi email: 403; akun pending: 403 ACCOUNT_NOT_APPROVED.
        $unverified = $this->customer(['email' => $guestEmail, 'email_verified_at' => null]);
        $this->actingAs($unverified)->postJson($this->customerUrl($rfq, $offer->id, 'accept'))->assertStatus(403)->assertJsonPath('code', 'OFFER_EMAIL_NOT_VERIFIED');
        $unverified->forceFill(['email_verified_at' => now(), 'status' => User::STATUS_PENDING])->save();
        $this->actingAs($unverified->fresh())->postJson($this->customerUrl($rfq, $offer->id, 'accept'))->assertStatus(403)->assertJsonPath('code', 'ACCOUNT_NOT_APPROVED');

        // Aktif + terverifikasi: RFQ ditautkan ke akunnya saat menerima.
        $unverified->forceFill(['status' => User::STATUS_ACTIVE])->save();
        $this->actingAs($unverified->fresh())->postJson($this->customerUrl($rfq, $offer->id, 'accept'))->assertOk()->assertJsonPath('data.status', 'accepted');
        $this->assertSame($unverified->id, $rfq->fresh()->user_id);
    }

    public function test_currency_mismatch_blocks_accept_until_admin_reissues(): void
    {
        $this->setUpExport();
        $rfq = QuoteRequest::create([
            'number' => 'RFQ-'.now()->format('Ym').'-0901', 'status' => 'new', 'user_id' => null, 'locale' => 'en', 'company_name' => 'Rubber Trade Sdn. Bhd.',
            'business_type' => 'distributor', 'company_address' => ['countryCode' => 'MY', 'addressLine' => 'Johor'], 'pic_name' => 'Ahmad',
            'pic_phone' => '+60123', 'pic_email' => 'ahmad.baru@rubbertrade.example', 'tracking_token' => Str::random(48),
        ]);
        $offer = $this->propose($rfq, ['currency' => 'IDR']);
        // Akun dengan email itu ternyata customer ekspor (USD).
        $exporter = $this->customer(['email' => 'ahmad.baru@rubbertrade.example', 'locale' => 'en']);
        $exporter->profile()->create(['company' => 'Rubber Trade Sdn. Bhd.', 'market' => 'export', 'country_code' => 'MY']);

        $this->actingAs($exporter)->getJson('/api/v1/customer/requests/'.$rfq->number)->assertNotFound(); // belum tertaut
        $this->actingAs($exporter)->postJson($this->customerUrl($rfq, $offer->id, 'accept'))->assertStatus(409)
            ->assertJsonPath('code', 'OFFER_CURRENCY_MISMATCH')->assertJsonPath('meta.offerCurrency', 'IDR')->assertJsonPath('meta.accountCurrency', 'USD');
        $this->assertSame('proposed', $offer->fresh()->status);

        // Admin menerbitkan ulang: mata uang kini terkunci ke USD (akun dengan email PIC).
        $this->actingAs($this->admin)->getJson('/api/v1/admin/quote-requests/'.$rfq->number)->assertOk()
            ->assertJsonPath('data.offerDefaults.currency', 'USD')->assertJsonPath('data.offerDefaults.currencyLocked', true)
            ->assertJsonPath('data.offerDefaults.lines.0.unitPrice', null);
        $usd = $this->propose($rfq, ['lines' => [['productId' => $this->rubber->id, 'qty' => 200, 'unitPrice' => 1150]]]);
        $this->assertSame('USD', $usd->currency);
        $this->actingAs($exporter)->postJson($this->customerUrl($rfq, $usd->id, 'accept'))->assertOk()->assertJsonPath('data.activeOffer.currency', 'USD');

        // Checkout FOB USD dengan harga terkunci.
        $response = $this->actingAs($exporter)->withHeaders(['Idempotency-Key' => 'offer-usd-1'])->postJson('/api/v1/customer/orders', [
            'rfqOfferId' => $usd->id, 'deliveryTermCode' => 'fob', 'paymentTermCode' => 'tt_advance',
            'paymentMethodCode' => $this->manualTransfer->code, 'bankAccountId' => $this->usdBank->id,
        ])->assertCreated();
        $response->assertJsonPath('data.currency', 'USD')->assertJsonPath('data.items.0.unitPrice', 1150)->assertJsonPath('data.subtotal', 230000)
            ->assertJsonPath('data.rfqOffer.rfqNumber', $rfq->number);
    }

    public function test_checkout_uses_locked_offer_prices_and_ignores_client_items(): void
    {
        $rfq = $this->rfq();
        $offer = $this->acceptedOffer($rfq);
        $rubberStock = $this->rubber->fresh()->available;

        // Pratinjau /cart/quote dengan item palsu dari klien: diabaikan.
        $this->actingAs($this->buyer)->postJson('/api/v1/cart/quote', $this->offerCheckout($offer, [
            'items' => [['productSlug' => $this->otherCategory->slug, 'qty' => 1]],
        ]))->assertOk()
            ->assertJsonPath('data.rfqOfferId', $offer->id)
            ->assertJsonPath('data.items.0.unitPrice', 150000)
            ->assertJsonPath('data.items.1.productSlug', $this->quoteOnly->slug)
            ->assertJsonPath('data.items.1.unitPrice', 220000)
            ->assertJsonPath('data.subtotal', 15000000 + 1100000);

        $response = $this->actingAs($this->buyer)->withHeaders(['Idempotency-Key' => 'offer-1'])
            ->postJson('/api/v1/customer/orders', $this->offerCheckout($offer, [
                'items' => [['productSlug' => $this->rubber->slug, 'qty' => 1, 'unitPrice' => 1]],
                // Nomor PO/kontrak pembeli juga diterima di checkout penawaran (ASUMSI A-113).
                'poNumber' => ' PO-RFQ-7 ', 'poDate' => '2026-11-28',
            ]))->assertCreated();
        $response->assertJsonPath('data.status', 'pending_payment')
            ->assertJsonPath('data.poNumber', 'PO-RFQ-7')->assertJsonPath('data.poDate', '2026-11-28')
            ->assertJsonPath('data.items.0.qty', 100)
            ->assertJsonPath('data.items.0.unitPrice', 150000)
            ->assertJsonPath('data.items.1.qty', 5)
            ->assertJsonPath('data.subtotal', 16100000)
            ->assertJsonPath('data.category.id', $this->rubber->category_id)
            ->assertJsonPath('data.rfqOffer.offerId', $offer->id)
            ->assertJsonPath('data.rfqOffer.round', 1)
            ->assertJsonPath('data.rfqOffer.rfqNumber', $rfq->number);

        $order = Order::where('number', $response->json('data.number'))->firstOrFail();
        $this->assertSame($offer->id, $order->rfq_offer_id);
        $this->assertSame('ordered', $offer->fresh()->status);
        $this->assertSame('ordered', $rfq->fresh()->status);
        // Stok: produk berharga tetap direserve, produk "Penawaran" tidak.
        $this->assertSame($rubberStock - 100, $this->rubber->fresh()->available);
        $this->assertFalse((bool) $order->items()->where('product_id', $this->quoteOnly->id)->value('stock_tracked'));
        $this->assertSame(0, StockMovement::where('product_id', $this->quoteOnly->id)->count());

        // Satu order per penawaran: checkout kedua (kunci idempoten lain) ditolak; kunci sama = replay.
        $this->actingAs($this->buyer)->withHeaders(['Idempotency-Key' => 'offer-1'])->postJson('/api/v1/customer/orders', $this->offerCheckout($offer))->assertOk();
        $this->actingAs($this->buyer)->withHeaders(['Idempotency-Key' => 'offer-2'])->postJson('/api/v1/customer/orders', $this->offerCheckout($offer))
            ->assertStatus(409)->assertJsonPath('code', 'OFFER_NOT_ALLOWED')->assertJsonPath('meta.orderNumber', $order->number);
        $this->assertSame(1, Order::count());

        // Dibayar: commit stok hanya untuk baris bertanda stok; invoice terbit; laporan menghitung order ini.
        $paid = $this->payOrder($order);
        $this->assertSame('paid', $paid->status);
        $this->assertNotNull($paid->invoice_number);
        $this->assertSame(0, StockMovement::where('product_id', $this->quoteOnly->id)->count());
        $this->assertSame(1, StockMovement::where('product_id', $this->rubber->id)->where('type', 'commit')->count());

        $reports = $this->adminWith(['reports']);
        $this->actingAs($reports)->getJson('/api/v1/admin/reports/sales?year='.now()->year.'&month='.now()->month)->assertOk()
            ->assertJsonPath('data.summary.orders', 1)
            ->assertJsonPath('data.summary.revenue', $paid->grandTotalInt());
        $this->actingAs($this->admin)->getJson('/api/v1/admin/orders/'.$order->number)->assertOk()->assertJsonPath('data.rfqOffer.rfqNumber', $rfq->number);
    }

    public function test_checkout_rejects_offers_that_are_not_accepted_expired_or_of_other_customers(): void
    {
        $rfq = $this->rfq();
        $offer = $this->propose($rfq);
        $this->actingAs($this->buyer)->postJson('/api/v1/customer/orders', $this->offerCheckout($offer))
            ->assertStatus(409)->assertJsonPath('code', 'OFFER_NOT_ALLOWED');

        $this->actingAs($this->buyer)->postJson($this->customerUrl($rfq, $offer->id, 'accept'))->assertOk();
        $other = $this->customer(['email' => 'lain@contoh.co.id']);
        $this->actingAs($other)->postJson('/api/v1/cart/quote', $this->offerCheckout($offer))->assertNotFound();

        Carbon::setTestNow(now()->addDays(20));
        $this->actingAs($this->buyer)->postJson('/api/v1/customer/orders', $this->offerCheckout($offer))
            ->assertStatus(409)->assertJsonPath('code', 'OFFER_EXPIRED');
        $this->assertSame(0, Order::count());

        // Keranjang biasa tetap menolak produk harga "Penawaran".
        $this->actingAs($this->buyer)->postJson('/api/v1/cart/quote', ['items' => [['productSlug' => $this->quoteOnly->slug, 'qty' => 1]]])
            ->assertStatus(422)->assertJsonValidationErrors(['items.0.productSlug']);
    }

    public function test_expiry_command_is_idempotent_and_covers_accepted_offers(): void
    {
        $proposedRfq = $this->rfq();
        $this->propose($proposedRfq);
        $acceptedRfq = $this->rfq();
        $accepted = $this->acceptedOffer($acceptedRfq);
        Mail::fake();

        $this->artisan('rfq:offers-expire')->expectsOutput('0 offer(s) expired.')->assertExitCode(0);
        Carbon::setTestNow(now()->addDays(15));
        $this->artisan('rfq:offers-expire')->expectsOutput('2 offer(s) expired.')->assertExitCode(0);
        $this->artisan('rfq:offers-expire')->expectsOutput('0 offer(s) expired.')->assertExitCode(0);

        $this->assertSame('expired', $accepted->fresh()->status);
        $this->assertSame('in_progress', $proposedRfq->fresh()->status);
        $this->assertSame('in_progress', $acceptedRfq->fresh()->status);
        Mail::assertQueued(OfferUpdate::class, 2);
        $this->assertSame(2, UserNotification::where('user_id', $this->buyer->id)->where('type', 'request.offer_expired')->count());
        $this->assertSame(2, UserNotification::where('user_id', $this->admin->id)->where('type', 'admin.rfq_offer_expired')->count());

        // Perpanjang penawaran accepted yang kedaluwarsa = kembali accepted dan bisa di-checkout.
        $this->actingAs($this->admin)->putJson($this->adminUrl($acceptedRfq, '/'.$accepted->id.'/extend'), ['validUntil' => now()->addDays(3)->toDateString()])
            ->assertOk()->assertJsonPath('data.status', 'accepted')->assertJsonPath('data.activeOffer.status', 'accepted');
        $this->actingAs($this->buyer)->postJson('/api/v1/customer/orders', $this->offerCheckout($accepted))->assertCreated();
    }

    public function test_offer_emails_render_for_requester_and_admin_in_both_languages(): void
    {
        $rfq = $this->rfq();
        $offer = $this->propose($rfq);
        $this->actingAs($this->buyer)->postJson($this->customerUrl($rfq, $offer->id, 'reject'), ['reason' => 'Terlalu mahal'])->assertOk();
        $this->app->instance('mailer', (new MailManager($this->app))->mailer());

        $admin = (new OfferResponseAdmin($rfq->fresh(), $offer->fresh(), 'rejected', $this->admin))->render();
        $this->assertStringContainsString('Terlalu mahal', $admin);
        $this->assertStringContainsString('/admin/quote-requests/'.$rfq->number, $admin);

        $rfq->forceFill(['locale' => 'en'])->save();
        foreach (['sent', 'revised', 'extended', 'counter_accepted', 'expired'] as $event) {
            $html = (new OfferUpdate($rfq->fresh(), $offer->fresh(), $event))->render();
            $this->assertStringContainsString($rfq->number, $html);
        }
        $this->assertStringContainsString('Price offer for', (new OfferUpdate($rfq->fresh(), $offer->fresh(), 'sent'))->build()->subject);
    }

    public function test_manual_status_change_is_limited_and_closing_withdraws_open_offer(): void
    {
        $rfq = $this->rfq();
        $offer = $this->propose($rfq);
        $this->actingAs($this->admin)->putJson('/api/v1/admin/quote-requests/'.$rfq->number.'/status', ['status' => 'accepted'])
            ->assertStatus(409)->assertJsonPath('code', 'INVALID_TRANSITION');
        $this->actingAs($this->admin)->putJson('/api/v1/admin/quote-requests/'.$rfq->number.'/status', ['status' => 'in_progress'])
            ->assertStatus(409);
        $this->actingAs($this->admin)->putJson('/api/v1/admin/quote-requests/'.$rfq->number.'/status', ['status' => 'cancelled', 'note' => 'Duplikat'])
            ->assertOk()->assertJsonPath('data.status', 'cancelled')->assertJsonPath('data.activeOffer', null);
        $this->assertSame('superseded', $offer->fresh()->status);
        $this->actingAs($this->buyer)->postJson($this->customerUrl($rfq, $offer->id, 'accept'))->assertStatus(409)->assertJsonPath('code', 'OFFER_STALE');
        $this->actingAs($this->admin)->postJson($this->adminUrl($rfq), ['lines' => $this->lines()])->assertStatus(409)->assertJsonPath('code', 'OFFER_NOT_ALLOWED');
    }

    public function test_service_never_trusts_override_for_products_outside_the_offer(): void
    {
        $offer = $this->acceptedOffer();
        $quote = app(\App\Services\Commerce\OrderCalculator::class)->quote(
            $this->buyer,
            [['productId' => $this->rubber->id, 'qty' => 100]],
            null, null, null, null, null, null,
            $offer->priceOverrides()
        );
        $this->assertSame(150000, $quote->items[0]['unitPrice']);
        $this->assertFalse($quote->items[0]['promoApplied']);

        $this->expectException(\Illuminate\Validation\ValidationException::class);
        app(\App\Services\Commerce\OrderCalculator::class)->quote(
            $this->buyer,
            [['productId' => $this->otherCategory->id, 'qty' => 1]],
            null, null, null, null, null, null,
            $offer->priceOverrides()
        );
    }

    public function test_order_from_offer_can_be_cancelled_without_touching_untracked_stock(): void
    {
        $offer = $this->acceptedOffer();
        $order = app(CheckoutService::class)->place($this->buyer, $this->offerCheckout($offer));
        $before = $this->rubber->fresh()->available;
        $this->actingAs($this->buyer)->postJson('/api/v1/customer/orders/'.$order->number.'/cancel', ['reason' => 'Berubah rencana'])->assertOk();
        $this->assertSame($before + 100, $this->rubber->fresh()->available);
        $this->assertSame(0, StockMovement::where('product_id', $this->quoteOnly->id)->count());
        $this->assertSame(Category::find($this->rubber->category_id)->id, $order->fresh()->category_id);
    }

    // Setting rfq_offer_allow_voucher (2026-11-30): bawaan boleh; mati = 409 VOUCHER_INVALID reason rfq_offer hanya untuk order penawaran.
    public function test_voucher_on_offer_orders_follows_the_setting(): void
    {
        $voucher = $this->makeVoucher(['code' => 'NEGO10']);
        $offer = $this->acceptedOffer();

        $this->actingAs($this->buyer)->postJson('/api/v1/cart/quote', $this->offerCheckout($offer, ['voucherCode' => 'NEGO10']))
            ->assertOk()->assertJsonPath('data.voucher.code', 'NEGO10');

        $this->commerceSettings(['rfq_offer_allow_voucher' => false]);
        $this->actingAs($this->buyer)->postJson('/api/v1/cart/quote', $this->offerCheckout($offer, ['voucherCode' => 'nego10']))
            ->assertStatus(409)->assertJsonPath('code', 'VOUCHER_INVALID')->assertJsonPath('meta.reason', 'rfq_offer')->assertJsonPath('meta.code', 'NEGO10');
        $this->actingAs($this->buyer)->withHeaders(['Idempotency-Key' => 'offer-voucher-off'])
            ->postJson('/api/v1/customer/orders', $this->offerCheckout($offer, ['voucherCode' => 'NEGO10']))
            ->assertStatus(409)->assertJsonPath('meta.reason', 'rfq_offer');
        $this->assertSame(0, Order::count());
        // Tanpa voucher tetap bisa dipesan; keranjang biasa tetap boleh memakai voucher.
        $this->actingAs($this->buyer)->withHeaders(['Idempotency-Key' => 'offer-no-voucher'])
            ->postJson('/api/v1/customer/orders', $this->offerCheckout($offer))->assertCreated();
        $this->actingAs($this->buyer)->postJson('/api/v1/cart/quote', $this->checkoutPayload($this->rubber, 25, ['voucherCode' => $voucher->code]))
            ->assertOk()->assertJsonPath('data.voucher.code', 'NEGO10');
    }

    // Setting allow_multi_factory_orders mati: penawaran juga satu pabrik asal (422 MIXED_FACTORIES saat admin membuat).
    public function test_offer_lines_must_share_a_factory_when_multi_factory_orders_are_off(): void
    {
        $bamban = \App\Models\FactoryLocation::where('code', 'sei-bamban')->firstOrFail();
        $this->quoteOnly->update(['factory_location_id' => $bamban->id]);
        $rfq = $this->rfq();

        $this->commerceSettings(['allow_multi_factory_orders' => false]);
        $this->actingAs($this->admin)->postJson($this->adminUrl($rfq), ['lines' => $this->lines()])
            ->assertStatus(422)->assertJsonPath('code', 'MIXED_FACTORIES')->assertJsonCount(2, 'meta.factories');
        $this->assertSame(0, RfqOffer::count());

        $this->commerceSettings(['allow_multi_factory_orders' => true]);
        $offer = $this->acceptedOffer($rfq);
        // Penawaran lama dua pabrik yang sudah disetujui ikut aturan saat checkout bila setting dimatikan kemudian.
        $this->commerceSettings(['allow_multi_factory_orders' => false]);
        $this->actingAs($this->buyer)->postJson('/api/v1/cart/quote', $this->offerCheckout($offer))
            ->assertStatus(422)->assertJsonPath('code', 'MIXED_FACTORIES');
    }
}
