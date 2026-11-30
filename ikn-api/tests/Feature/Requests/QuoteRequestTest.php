<?php

namespace Tests\Feature\Requests;

use App\Mail\Requests\RequestReceived;
use App\Mail\Requests\RequestStatusChanged;
use App\Mail\Requests\RequestSubmittedAdmin;
use App\Models\Media;
use App\Models\QuoteRequest;
use App\Models\UserNotification;
use App\Services\Requests\RequestNumberGenerator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\Support\CatalogFixtures;
use Tests\Support\SeedsRegions;
use Tests\TestCase;

// Permintaan penawaran harga (RFQ, ASUMSI A-100): kirim tamu/customer, nomor, pelacakan, klaim, status admin.
class QuoteRequestTest extends TestCase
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
        $product = $this->product ??= $this->makeProduct(['slug' => 'resiprene-35', 'price_mode' => 'quote', 'price' => null, 'unit' => 'kg']);

        return array_replace_recursive([
            'companyName' => 'PT Cat Nusantara',
            'businessType' => 'manufacturer',
            'companyAddress' => [
                'countryCode' => 'ID',
                'provinceCode' => '12',
                'regencyCode' => '12.71',
                'addressLine' => 'Jl. Industri No. 5',
                'lat' => 3.6,
                'lng' => 98.7,
            ],
            'picName' => 'Rizky',
            'picPhone' => '081288899900',
            'picEmail' => 'Rizky@CatNusantara.co.id',
            'remark' => 'Butuh CoA',
            'items' => [['productId' => $product->id, 'quantity' => 5000, 'specNote' => 'Kemasan 25 kg']],
        ], $overrides);
    }

    public function test_guest_submits_rfq_with_indonesian_address_and_admins_are_notified(): void
    {
        $orders = $this->adminWith(['orders']);
        $this->adminWith(['news']);

        $response = $this->postJson('/api/v1/quote-requests', $this->payload())->assertCreated();
        $number = $response->json('data.number');
        $this->assertMatchesRegularExpression('/^RFQ-\d{6}-0001$/', $number);

        $rfq = QuoteRequest::where('number', $number)->firstOrFail();
        $this->assertNull($rfq->user_id);
        $this->assertSame('rizky@catnusantara.co.id', $rfq->pic_email);
        $this->assertSame('Sumatera Utara', $rfq->company_address['province']);
        $this->assertSame('Kota Medan', $rfq->company_address['city']);
        $this->assertSame(1, $rfq->items()->count());
        $this->assertSame('new', $rfq->histories()->first()->to_status);
        $this->assertSame('guest', $rfq->histories()->first()->actor_type);

        Mail::assertQueued(RequestReceived::class, fn ($mail) => $mail->hasTo('rizky@catnusantara.co.id'));
        Mail::assertQueued(RequestSubmittedAdmin::class, fn ($mail) => $mail->hasTo($orders->email));
        Mail::assertQueued(RequestSubmittedAdmin::class, 1);
        $this->assertSame(1, UserNotification::where('user_id', $orders->id)->where('type', 'admin.quote_request_new')->count());

        $badges = $this->actingAs($orders)->getJson('/api/v1/admin/badges')->assertOk();
        $this->assertSame(1, $badges->json('data.quoteRequests'));
    }

    public function test_received_email_renders_with_tracking_link(): void
    {
        $this->postJson('/api/v1/quote-requests', $this->payload())->assertCreated();
        $rfq = QuoteRequest::firstOrFail();
        $html = $this->renderMail(new RequestReceived($rfq));
        $this->assertStringContainsString($rfq->number, $html);
        $this->assertStringContainsString('permintaan?token='.$rfq->tracking_token, $html);
    }

    public function test_validation_requires_other_text_and_region_for_indonesia(): void
    {
        $this->postJson('/api/v1/quote-requests', $this->payload(['businessType' => 'other']))
            ->assertStatus(422)->assertJsonValidationErrors(['businessTypeOther']);

        $this->postJson('/api/v1/quote-requests', $this->payload(['businessType' => 'other', 'businessTypeOther' => 'Koperasi']))
            ->assertCreated();
        $this->assertSame('Koperasi', QuoteRequest::latest('id')->first()->businessTypeLabel());

        $payload = $this->payload();
        unset($payload['companyAddress']['regencyCode']);
        $this->postJson('/api/v1/quote-requests', $payload)->assertStatus(422)->assertJsonValidationErrors(['companyAddress.regencyCode']);

        // Kabupaten bukan anak provinsi.
        $this->postJson('/api/v1/quote-requests', $this->payload(['companyAddress' => ['regencyCode' => '31.75']]))
            ->assertStatus(422)->assertJsonValidationErrors(['companyAddress.regencyCode']);

        $this->postJson('/api/v1/quote-requests', $this->payload(['picPhone' => '12']))
            ->assertStatus(422)->assertJsonValidationErrors(['picPhone']);
    }

    public function test_foreign_address_uses_free_text_province_and_city(): void
    {
        $payload = $this->payload(['companyAddress' => ['countryCode' => 'my', 'provinceCode' => null, 'regencyCode' => null]]);
        $this->postJson('/api/v1/quote-requests', $payload)->assertStatus(422)
            ->assertJsonValidationErrors(['companyAddress.province', 'companyAddress.city']);

        $payload['companyAddress']['province'] = 'Selangor';
        $payload['companyAddress']['city'] = 'Shah Alam';
        $this->postJson('/api/v1/quote-requests', $payload)->assertCreated();

        $address = QuoteRequest::firstOrFail()->company_address;
        $this->assertSame('MY', $address['countryCode']);
        $this->assertSame('Selangor', $address['province']);
        $this->assertNull($address['provinceCode']);
    }

    public function test_unpublished_product_is_rejected(): void
    {
        $hidden = $this->makeProduct(['is_published' => false]);
        $this->postJson('/api/v1/quote-requests', $this->payload(['items' => [['productId' => $hidden->id, 'quantity' => 1]]]))
            ->assertStatus(422)->assertJsonValidationErrors(['items.0.productId']);
    }

    public function test_logged_in_customer_owns_request_and_sees_it_in_portal(): void
    {
        $customer = $this->customer(['email' => 'budi@contoh.co.id']);
        $this->actingAs($customer)->postJson('/api/v1/quote-requests', $this->payload())->assertCreated();
        $rfq = QuoteRequest::firstOrFail();
        $this->assertSame($customer->id, $rfq->user_id);
        $this->assertSame('customer', $rfq->histories()->first()->actor_type);

        $list = $this->actingAs($customer)->getJson('/api/v1/customer/requests')->assertOk();
        $this->assertSame($rfq->number, $list->json('data.0.number'));
        $this->actingAs($customer)->getJson('/api/v1/customer/requests/'.$rfq->number)->assertOk()
            ->assertJsonPath('data.kind', 'rfq')
            ->assertJsonMissing(['allowedTransitions']);

        $other = $this->customer();
        $this->actingAs($other)->getJson('/api/v1/customer/requests/'.$rfq->number)->assertNotFound();
    }

    public function test_numbers_are_sequential_per_month_and_unique(): void
    {
        $generator = app(RequestNumberGenerator::class);
        Carbon::setTestNow('2026-11-30 10:00:00');
        $a = DB::transaction(fn () => $generator->next('RFQ', 'quote_requests'));
        $this->assertSame('RFQ-202611-0001', $a);

        $this->postJson('/api/v1/quote-requests', $this->payload())->assertCreated();
        $this->postJson('/api/v1/quote-requests', $this->payload())->assertCreated();
        $this->assertSame(['RFQ-202611-0001', 'RFQ-202611-0002'], QuoteRequest::orderBy('id')->pluck('number')->all());

        Carbon::setTestNow('2026-12-01 08:00:00');
        $this->postJson('/api/v1/quote-requests', $this->payload())->assertCreated();
        $this->assertSame('RFQ-202612-0001', QuoteRequest::latest('id')->value('number'));
        Carbon::setTestNow();

        // Kolom number unique: nomor ganda ditolak DB.
        $this->expectException(\Illuminate\Database\QueryException::class);
        $copy = QuoteRequest::firstOrFail()->replicate();
        $copy->tracking_token = str_repeat('x', 48);
        $copy->save();
    }

    public function test_number_lock_blocks_a_parallel_connection_until_commit(): void
    {
        DB::transaction(function () {
            app(RequestNumberGenerator::class)->next('RFQ', 'quote_requests');

            // Koneksi kedua (proses lain) tidak bisa mengambil kunci nomor RFQ selama transaksi ini terbuka.
            config(['database.connections.probe' => config('database.connections.'.config('database.default'))]);
            $free = DB::connection('probe')->selectOne("SELECT pg_try_advisory_xact_lock(hashtext('request_number:RFQ')) AS ok")->ok;
            $otherPrefix = DB::connection('probe')->selectOne("SELECT pg_try_advisory_xact_lock(hashtext('request_number:SMP')) AS ok")->ok;
            DB::disconnect('probe');

            $this->assertFalse((bool) $free);
            $this->assertTrue((bool) $otherPrefix);
        });
    }

    public function test_tracking_by_number_and_email_and_by_token(): void
    {
        $this->postJson('/api/v1/quote-requests', $this->payload())->assertCreated();
        $rfq = QuoteRequest::firstOrFail();

        $this->postJson('/api/v1/requests/track', ['number' => strtolower($rfq->number), 'email' => 'RIZKY@catnusantara.co.id'])
            ->assertOk()->assertJsonPath('data.number', $rfq->number)->assertJsonPath('data.history.0.toStatus', 'new');
        $this->postJson('/api/v1/requests/track', ['number' => $rfq->number, 'email' => 'lain@contoh.co.id'])->assertNotFound();
        $this->postJson('/api/v1/requests/track', ['number' => 'SMP-202611-0001', 'email' => 'rizky@catnusantara.co.id'])->assertNotFound();

        $this->getJson('/api/v1/requests/track/'.$rfq->tracking_token)->assertOk()->assertJsonPath('data.number', $rfq->number);
        $this->getJson('/api/v1/requests/track/'.str_repeat('a', 48))->assertNotFound();
    }

    public function test_guest_request_is_claimed_when_customer_with_same_verified_email_logs_in(): void
    {
        $this->postJson('/api/v1/quote-requests', $this->payload())->assertCreated();
        $customer = $this->customer(['email' => 'rizky@catnusantara.co.id', 'password' => bcrypt('Rahasia123')]);

        $this->fromFrontend()->postJson('/api/v1/auth/login', ['email' => 'rizky@catnusantara.co.id', 'password' => 'Rahasia123'])->assertOk();
        $this->assertSame($customer->id, QuoteRequest::firstOrFail()->user_id);

        // Tamu lain dengan email berbeda: tidak diklaim akun ini.
        $this->app['auth']->forgetGuards();
        $this->flushSession();
        $this->postJson('/api/v1/quote-requests', $this->payload(['picEmail' => 'orang.lain@contoh.co.id']))->assertCreated();
        $this->assertNull(QuoteRequest::where('pic_email', 'orang.lain@contoh.co.id')->value('user_id'));
    }

    public function test_unverified_account_does_not_claim(): void
    {
        $this->postJson('/api/v1/quote-requests', $this->payload())->assertCreated();
        $user = $this->customer(['email' => 'rizky@catnusantara.co.id', 'email_verified_at' => null]);
        $this->assertSame(0, app(\App\Services\Requests\RequestTracker::class)->claimFor($user));
        $this->assertNull(QuoteRequest::firstOrFail()->user_id);
    }

    public function test_admin_status_transitions_write_history_and_email_requester(): void
    {
        $this->postJson('/api/v1/quote-requests', $this->payload())->assertCreated();
        $rfq = QuoteRequest::firstOrFail();
        $admin = $this->adminWith(['orders']);

        $list = $this->actingAs($admin)->getJson('/api/v1/admin/quote-requests?status=new')->assertOk();
        $this->assertSame(1, $list->json('meta.total'));
        $this->assertSame(1, $list->json('meta.counts.new'));

        $this->actingAs($admin)->getJson('/api/v1/admin/quote-requests/'.$rfq->number)->assertOk()
            ->assertJsonPath('data.allowedTransitions', ['in_progress', 'closed', 'cancelled']);

        $this->actingAs($admin)->putJson('/api/v1/admin/quote-requests/'.$rfq->number.'/status', ['status' => 'in_progress', 'note' => 'Sedang dihitung'])
            ->assertOk()->assertJsonPath('data.status', 'in_progress')
            ->assertJsonPath('data.history.1.note', 'Sedang dihitung')
            ->assertJsonPath('data.history.1.actorName', $admin->name);
        Mail::assertQueued(RequestStatusChanged::class, fn ($mail) => $mail->hasTo('rizky@catnusantara.co.id'));

        // Pemohon tidak melihat nama admin.
        $this->getJson('/api/v1/requests/track/'.$rfq->tracking_token)->assertJsonPath('data.history.1.actorName', null);

        $this->actingAs($admin)->putJson('/api/v1/admin/quote-requests/'.$rfq->number.'/status', ['status' => 'closed'])->assertOk();
        $this->actingAs($admin)->putJson('/api/v1/admin/quote-requests/'.$rfq->number.'/status', ['status' => 'in_progress'])
            ->assertStatus(409)->assertJsonPath('code', 'INVALID_TRANSITION');
        $this->actingAs($admin)->putJson('/api/v1/admin/quote-requests/'.$rfq->number.'/status', ['status' => 'bogus'])->assertStatus(422);

        $this->assertSame(3, $rfq->histories()->count());
    }

    public function test_admin_without_orders_module_is_forbidden(): void
    {
        $this->postJson('/api/v1/quote-requests', $this->payload())->assertCreated();
        $admin = $this->adminWith(['news']);
        $this->actingAs($admin)->getJson('/api/v1/admin/quote-requests')->assertForbidden();
        $this->assertNull($this->actingAs($admin)->getJson('/api/v1/admin/badges')->json('data.quoteRequests'));
    }

    public function test_attachment_is_private_and_reachable_by_owner_admin_and_token(): void
    {
        Storage::fake('private');
        $customer = $this->customer(['email' => 'rizky@catnusantara.co.id']);
        $payload = $this->payload();

        $this->actingAs($customer)->post('/api/v1/quote-requests', [
            'payload' => json_encode($payload),
            'attachment' => UploadedFile::fake()->create('gambar-teknik.pdf', 200, 'application/pdf'),
        ], ['Accept' => 'application/json'])->assertCreated();

        $rfq = QuoteRequest::firstOrFail();
        $media = Media::findOrFail($rfq->attachment_media_id);
        $this->assertSame(Media::DISK_PRIVATE, $media->disk);

        $this->actingAs($customer)->get('/api/v1/files/'.$media->id)->assertOk();
        $this->actingAs($this->customer())->getJson('/api/v1/files/'.$media->id)->assertForbidden();
        $this->actingAs($this->adminWith(['orders']))->get('/api/v1/files/'.$media->id)->assertOk();

        $this->app['auth']->forgetGuards();
        $this->get('/api/v1/requests/track/'.$rfq->tracking_token.'/attachment')->assertOk();
        $this->getJson('/api/v1/requests/track/'.str_repeat('b', 48).'/attachment')->assertNotFound();
    }

    public function test_attachment_type_is_checked(): void
    {
        Storage::fake('private');
        $this->post('/api/v1/quote-requests', [
            'payload' => json_encode($this->payload()),
            'attachment' => UploadedFile::fake()->create('virus.exe', 10, 'application/x-msdownload'),
        ], ['Accept' => 'application/json'])->assertStatus(415);
        $this->assertSame(0, QuoteRequest::count());
    }

    public function test_config_lists_business_types(): void
    {
        $this->getJson('/api/v1/requests/config')->assertOk()
            ->assertJsonPath('data.businessTypes.0.code', 'manufacturer')
            ->assertJsonPath('data.businessTypes.6.code', 'other');
    }

    public function test_prefill_uses_profile_and_default_address(): void
    {
        $customer = $this->customer(['name' => 'Budi Santoso']);
        $customer->profile()->create(['company' => 'PT Coating', 'phone' => '+6281234567890', 'country_code' => 'ID']);
        $this->actingAs($customer)->postJson('/api/v1/customer/addresses', $this->jakartaAddress(['isDefault' => true]))->assertCreated();

        $this->actingAs($customer)->getJson('/api/v1/customer/requests/prefill')->assertOk()
            ->assertJsonPath('data.companyName', 'PT Coating')
            ->assertJsonPath('data.picName', 'Budi Santoso')
            ->assertJsonPath('data.companyAddress.provinceCode', '31')
            ->assertJsonPath('data.companyAddress.regencyCode', '31.75');
    }
}
