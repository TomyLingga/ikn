<?php

namespace Tests\Feature\Requests;

use App\Mail\Requests\RequestReceived;
use App\Mail\Requests\RequestStatusChanged;
use App\Mail\Requests\RequestSubmittedAdmin;
use App\Models\SampleRequest;
use App\Models\UserNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\Support\CatalogFixtures;
use Tests\Support\SeedsRegions;
use Tests\TestCase;

// Permintaan sampel (ASUMSI A-101): alamat kirim, persetujuan dengan penanggung ongkir, tolak, kirim, terima.
class SampleRequestTest extends TestCase
{
    use CatalogFixtures, RefreshDatabase, SeedsRegions;

    /** Ganti pengguna di tengah test: guard sanctum menyimpan pengguna sebelumnya, jadi dilupakan dulu. */
    public function actingAs($user, $guard = null)
    {
        $this->app['auth']->forgetGuards();

        return parent::actingAs($user, $guard);
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRegions();
        Mail::fake();
    }

    private ?\App\Models\Product $product = null;

    /** Email dirender dengan mailer asli (Mail::fake menggantikan mailer). */
    private function renderMail($mailable): string
    {
        $this->app->instance('mailer', (new \Illuminate\Mail\MailManager($this->app))->mailer());

        return $mailable->render();
    }

    private function payload(array $overrides = []): array
    {
        $product = $this->product ??= $this->makeProduct(['slug' => 'sarung-egrek', 'unit' => 'pcs']);

        return array_replace_recursive([
            'companyName' => 'Rubber Trade Sdn. Bhd.',
            'businessType' => 'distributor',
            'companyAddress' => [
                'countryCode' => 'MY',
                'province' => 'Selangor',
                'city' => 'Shah Alam',
                'addressLine' => 'Lot 12, Jalan Industri',
            ],
            'picName' => 'Ahmad',
            'picPhone' => '+60123456789',
            'picEmail' => 'ahmad@rubbertrade.example',
            'items' => [['productId' => $product->id, 'quantity' => 2]],
            'shippingSameAsCompany' => false,
            'shippingAddress' => [
                'countryCode' => 'ID',
                'provinceCode' => '31',
                'regencyCode' => '31.75',
                'addressLine' => 'Gudang Cakung',
                'postalCode' => '13910',
                'lat' => -6.18,
                'lng' => 106.93,
            ],
        ], $overrides);
    }

    public function test_guest_submits_sample_request_with_separate_shipping_address(): void
    {
        $admin = $this->adminWith(['orders']);
        $response = $this->postJson('/api/v1/sample-requests', $this->payload())->assertCreated();
        $this->assertMatchesRegularExpression('/^SMP-\d{6}-0001$/', $response->json('data.number'));

        $sample = SampleRequest::firstOrFail();
        $this->assertSame('MY', $sample->company_address['countryCode']);
        $this->assertSame('Kota Administrasi Jakarta Timur', $sample->shipping_address['city']);
        $this->assertFalse($sample->shipping_same_as_company);

        Mail::assertQueued(RequestReceived::class, fn ($mail) => $mail->hasTo('ahmad@rubbertrade.example'));
        Mail::assertQueued(RequestSubmittedAdmin::class, fn ($mail) => $mail->hasTo($admin->email));
        $this->assertSame(1, UserNotification::where('user_id', $admin->id)->where('type', 'admin.sample_request_new')->count());
        $this->assertSame(1, $this->actingAs($admin)->getJson('/api/v1/admin/badges')->json('data.sampleRequests'));
    }

    public function test_shipping_address_requires_pin_and_postal_code(): void
    {
        $payload = $this->payload();
        unset($payload['shippingAddress']['lat'], $payload['shippingAddress']['postalCode']);
        $this->postJson('/api/v1/sample-requests', $payload)->assertStatus(422)
            ->assertJsonValidationErrors(['shippingAddress.lat', 'shippingAddress.postalCode']);
    }

    public function test_same_as_company_copies_company_address(): void
    {
        $payload = $this->payload([
            'shippingSameAsCompany' => true,
            'companyAddress' => ['postalCode' => '40000', 'lat' => 3.07, 'lng' => 101.52],
        ]);
        unset($payload['shippingAddress']);

        $this->postJson('/api/v1/sample-requests', $payload)->assertCreated();
        $sample = SampleRequest::firstOrFail();
        $this->assertTrue($sample->shipping_same_as_company);
        $this->assertSame('Shah Alam', $sample->shipping_address['city']);
        $this->assertSame(3.07, $sample->shipping_address['lat']);
    }

    public function test_approve_requires_payer_reject_requires_reason_ship_requires_tracking(): void
    {
        $this->postJson('/api/v1/sample-requests', $this->payload())->assertCreated();
        $sample = SampleRequest::firstOrFail();
        $admin = $this->adminWith(['orders']);
        $url = '/api/v1/admin/sample-requests/'.$sample->number.'/status';

        $this->actingAs($admin)->putJson($url, ['status' => 'approved'])->assertStatus(422)->assertJsonValidationErrors(['shippingPayer', 'items']);
        $this->actingAs($admin)->putJson($url, ['status' => 'rejected'])->assertStatus(422)->assertJsonValidationErrors(['note']);
        $this->actingAs($admin)->putJson($url, ['status' => 'shipped'])->assertStatus(422)->assertJsonValidationErrors(['courier', 'trackingNumber']);

        // Belum disetujui: tidak bisa langsung dikirim.
        $this->actingAs($admin)->putJson($url, ['status' => 'shipped', 'courier' => 'JNE', 'trackingNumber' => 'X1'])
            ->assertStatus(409)->assertJsonPath('code', 'INVALID_TRANSITION');

        $items = [['id' => $sample->items()->value('id'), 'approvedQuantity' => 2]];
        $this->actingAs($admin)->putJson($url, ['status' => 'approved', 'shippingPayer' => 'customer', 'note' => 'Ongkir dibayar pemohon', 'items' => $items])
            ->assertOk()->assertJsonPath('data.shippingPayer', 'customer')->assertJsonPath('data.decisionNote', 'Ongkir dibayar pemohon');
        Mail::assertQueued(RequestStatusChanged::class, fn ($mail) => $mail->hasTo('ahmad@rubbertrade.example') && $mail->history->to_status === 'approved');

        $this->actingAs($admin)->putJson($url, ['status' => 'shipped', 'courier' => 'DHL', 'trackingNumber' => 'DHL123', 'shippedAt' => '2026-11-30'])
            ->assertOk()->assertJsonPath('data.trackingNumber', 'DHL123')->assertJsonPath('data.courier', 'DHL');

        $this->actingAs($admin)->putJson($url, ['status' => 'delivered'])->assertOk()->assertJsonPath('data.status', 'delivered');
        $this->actingAs($admin)->putJson($url, ['status' => 'cancelled'])->assertStatus(409);

        $sample->refresh();
        $this->assertSame(['new', 'approved', 'shipped', 'delivered'], $sample->histories()->pluck('to_status')->all());
        $this->assertNotNull($sample->delivered_at);
        Mail::assertQueued(RequestStatusChanged::class, 3);

        // Email status bisa dirender (memuat resi dan tautan pelacakan).
        $shipped = $sample->histories()->where('to_status', 'shipped')->firstOrFail();
        $html = $this->renderMail(new RequestStatusChanged($sample, $shipped));
        $this->assertStringContainsString('DHL123', $html);
        $this->assertStringContainsString($sample->tracking_token, $html);
    }

    public function test_reject_records_reason_and_requester_sees_it(): void
    {
        $this->postJson('/api/v1/sample-requests', $this->payload())->assertCreated();
        $sample = SampleRequest::firstOrFail();
        $admin = $this->adminWith(['orders']);

        $this->actingAs($admin)->putJson('/api/v1/admin/sample-requests/'.$sample->number.'/status', ['status' => 'rejected', 'note' => 'Stok sampel habis'])
            ->assertOk();

        $this->app['auth']->forgetGuards();
        $this->postJson('/api/v1/requests/track', ['number' => $sample->number, 'email' => 'ahmad@rubbertrade.example'])
            ->assertOk()->assertJsonPath('data.status', 'rejected')->assertJsonPath('data.decisionNote', 'Stok sampel habis')
            ->assertJsonPath('data.history.1.note', 'Stok sampel habis');
    }

    public function test_customer_gets_in_app_notification_on_status_change(): void
    {
        $customer = $this->customer(['email' => 'ahmad@rubbertrade.example']);
        $this->actingAs($customer)->postJson('/api/v1/sample-requests', $this->payload())->assertCreated();
        $sample = SampleRequest::firstOrFail();

        $this->actingAs($this->adminWith(['orders']))->putJson('/api/v1/admin/sample-requests/'.$sample->number.'/status', ['status' => 'approved', 'shippingPayer' => 'ikn', 'items' => [['id' => $sample->items()->value('id'), 'approvedQuantity' => 1]]])
            ->assertOk();
        $note = UserNotification::where('user_id', $customer->id)->where('type', 'request.status_changed')->firstOrFail();
        $this->assertSame('/dashboard/permintaan/'.$sample->number, $note->url);
        $this->assertStringContainsString('Disetujui', $note->body['id']);
        $this->assertStringContainsString('Approved', $note->body['en']);
    }

    public function test_admin_list_counts_and_open_filter(): void
    {
        $this->postJson('/api/v1/sample-requests', $this->payload())->assertCreated();
        $this->postJson('/api/v1/sample-requests', $this->payload(['companyName' => 'PT Lain']))->assertCreated();
        $admin = $this->adminWith(['orders']);
        $second = SampleRequest::where('company_name', 'PT Lain')->firstOrFail();
        $this->actingAs($admin)->putJson('/api/v1/admin/sample-requests/'.$second->number.'/status', ['status' => 'rejected', 'note' => 'Tidak sesuai'])->assertOk();

        $all = $this->actingAs($admin)->getJson('/api/v1/admin/sample-requests')->assertOk();
        $this->assertSame(2, $all->json('meta.total'));
        $this->assertSame(1, $all->json('meta.counts.new'));
        $this->assertSame(1, $all->json('meta.counts.rejected'));
        $this->assertSame(1, $this->actingAs($admin)->getJson('/api/v1/admin/sample-requests?status=open')->json('meta.total'));
        $this->assertSame(1, $this->actingAs($admin)->getJson('/api/v1/admin/sample-requests?q=lain')->json('meta.total'));
    }
}
