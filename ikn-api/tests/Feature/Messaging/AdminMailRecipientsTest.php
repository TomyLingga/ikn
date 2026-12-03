<?php

namespace Tests\Feature\Messaging;

use App\Mail\Account\CustomerRegisteredAdmin;
use App\Mail\Account\VerifyEmail;
use App\Mail\Commerce\FreightRequestedAdmin;
use App\Mail\Commerce\OrderPlaced;
use App\Mail\Commerce\OrderPlacedAdmin;
use App\Mail\Commerce\PaymentReceived;
use App\Mail\Requests\OfferResponseAdmin;
use App\Mail\Requests\RequestReceived;
use App\Mail\Requests\RequestSubmittedAdmin;
use App\Mail\Wbs\WbsReportAdmin;
use App\Models\Product;
use App\Models\QuoteRequest;
use App\Models\RfqOffer;
use App\Models\User;
use App\Models\UserNotification;
use App\Models\WbsReport;
use App\Services\Cms\SettingsService;
use App\Services\Commerce\OrderNotifier;
use App\Services\Notification\AdminMailRecipients;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\Support\CommerceFixtures;
use Tests\TestCase;

/**
 * Penerima email notifikasi admin per jenis (ASUMSI A-115): daftar di pengaturan `notify.<jenis>` terisi = email hanya
 * ke alamat itu (satu email per alamat, akun admin bermodul tidak dikirimi); kosong = akun admin aktif bermodul terkait.
 * Lonceng admin tidak berubah. Email dan lonceng WBS tidak memuat isi laporan.
 */
class AdminMailRecipientsTest extends TestCase
{
    use CommerceFixtures, RefreshDatabase;

    private const LIST = ['divisi@ptikn.com', 'manajer@ptikn.com'];

    private Product $product;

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
        $this->product = $this->makeProduct(['slug' => 'resiprene-35', 'price' => 185000, 'unit' => 'kg'], 1000, $this->makeCategory(['slug' => 'karet-sintetis']));
    }

    private function setList(string $type, array $emails): void
    {
        app(SettingsService::class)->update(['notify' => [$type => $emails]]);
    }

    /**
     * Jalankan $trigger dua kali: daftar kosong (hanya akun bermodul $module yang dikirimi), lalu daftar berisi dua
     * alamat (keduanya dikirimi, masing-masing satu email; akun bermodul tidak).
     */
    private function assertRecipients(string $type, string $module, string $mailable, callable $trigger): void
    {
        $moduleAdmin = $this->adminWith([$module], ['email' => $module.'.admin@ptikn.com']);
        $outsider = $this->adminWith(['news'], ['email' => 'berita.admin@ptikn.com']);

        Mail::fake();
        $trigger();
        Mail::assertQueued($mailable, 1);
        Mail::assertQueued($mailable, fn ($mail) => $mail->hasTo($moduleAdmin->email) && $mail->admin?->id === $moduleAdmin->id);
        Mail::assertNotQueued($mailable, fn ($mail) => $mail->hasTo($outsider->email));

        $this->setList($type, self::LIST);
        Mail::fake();
        $trigger();
        Mail::assertQueued($mailable, 2);
        foreach (self::LIST as $address) {
            Mail::assertQueued($mailable, fn ($mail) => $mail->hasTo($address) && count($mail->to) === 1 && $mail->admin === null && $mail->cc === [] && $mail->bcc === []);
        }
        Mail::assertNotQueued($mailable, fn ($mail) => $mail->hasTo($moduleAdmin->email) || $mail->hasTo($outsider->email));
    }

    private function rfqPayload(): array
    {
        return [
            'companyName' => 'PT Cat Nusantara',
            'businessType' => 'manufacturer',
            'companyAddress' => ['countryCode' => 'MY', 'province' => 'Selangor', 'city' => 'Shah Alam', 'addressLine' => 'Lot 12'],
            'picName' => 'Rizky',
            'picPhone' => '081288899900',
            'picEmail' => 'rizky@catnusantara.co.id',
            'items' => [['productId' => $this->product->id, 'quantity' => 500]],
        ];
    }

    // ---------------------------------------------------------------- per jenis

    public function test_wbs_reports_mail_the_wbs_list_or_wbs_admins_without_report_content(): void
    {
        $secret = 'Dugaan gratifikasi di bagian pengadaan';
        $body = 'Uraian rahasia: transfer ke rekening pribadi kepala gudang.';
        $this->assertRecipients(AdminMailRecipients::TYPE_WBS, 'wbs', WbsReportAdmin::class, function () use ($secret, $body) {
            $this->postJson('/api/v1/wbs', ['subject' => $secret, 'body' => $body, 'isAnonymous' => false, 'reporterName' => 'Pelapor Rahasia', 'reporterContact' => 'pelapor@mail.com'])
                ->assertCreated();
        });

        $report = WbsReport::orderByDesc('id')->firstOrFail();
        $wbsAdmin = User::where('email', 'wbs.admin@ptikn.com')->firstOrFail();

        // Lonceng admin modul wbs (keduanya laporan): hanya kode dan waktu.
        $notes = UserNotification::where('user_id', $wbsAdmin->id)->where('type', 'admin.wbs_report_new')->get();
        $this->assertCount(2, $notes);
        $note = $notes->last();
        $this->assertSame('/admin/whistleblowing', $note->url);
        $this->assertStringContainsString($report->code, $note->body['id']);
        $this->assertSame(0, UserNotification::where('user_id', User::where('email', 'berita.admin@ptikn.com')->value('id'))->count());

        // Email: kode, waktu, tautan panel admin; tidak ada subjek, isi, atau identitas pelapor, juga di payload antrean.
        $mail = null;
        Mail::assertQueued(WbsReportAdmin::class, function (WbsReportAdmin $queued) use (&$mail, $report) {
            $mail = $queued;

            return $queued->code === $report->code;
        });
        $this->app->instance('mailer', (new \Illuminate\Mail\MailManager($this->app))->mailer());
        $html = $mail->render();
        $this->assertStringContainsString($report->code, $html);
        $this->assertStringContainsString('WIB', $html);
        $this->assertStringContainsString('/admin/whistleblowing', $html);
        $this->assertStringContainsString('Halo,', $html);
        $haystack = $html.serialize($mail).json_encode($note->toArray()).(new WbsReportAdmin($report->code, '-'))->locale('en')->render();
        foreach ([$secret, 'gratifikasi', $body, 'rekening pribadi', 'Pelapor Rahasia', 'pelapor@mail.com'] as $needle) {
            $this->assertStringNotContainsString($needle, $haystack);
        }
    }

    public function test_quote_requests_mail_the_quote_list_or_orders_admins(): void
    {
        $this->assertRecipients(AdminMailRecipients::TYPE_QUOTE_REQUESTS, 'orders', RequestSubmittedAdmin::class, function () {
            $this->postJson('/api/v1/quote-requests', $this->rfqPayload())->assertCreated();
        });
        // Pemohon tetap menerima konfirmasinya; daftar sampel tidak ikut terpakai.
        Mail::assertQueued(RequestReceived::class, fn ($mail) => $mail->hasTo('rizky@catnusantara.co.id'));

        $this->setList(AdminMailRecipients::TYPE_SAMPLE_REQUESTS, ['lab@ptikn.com']);
        Mail::fake();
        $this->postJson('/api/v1/quote-requests', $this->rfqPayload())->assertCreated();
        Mail::assertNotQueued(RequestSubmittedAdmin::class, fn ($mail) => $mail->hasTo('lab@ptikn.com'));
    }

    public function test_customer_offer_responses_mail_the_quote_list_or_orders_admins(): void
    {
        $seq = 0;
        $this->assertRecipients(AdminMailRecipients::TYPE_QUOTE_REQUESTS, 'orders', OfferResponseAdmin::class, function () use (&$seq) {
            $seq++;
            $rfq = QuoteRequest::create([
                'number' => sprintf('RFQ-%s-09%02d', now()->format('Ym'), $seq), 'status' => QuoteRequest::STATUS_NEW, 'user_id' => $this->buyer->id,
                'locale' => 'id', 'company_name' => 'Coating Solutions Co.', 'business_type' => 'manufacturer',
                'company_address' => ['countryCode' => 'ID', 'addressLine' => 'Jl. Contoh 1'], 'pic_name' => $this->buyer->name, 'pic_phone' => '0811',
                'pic_email' => $this->buyer->email, 'tracking_token' => Str::random(48),
            ]);
            $rfq->items()->create(['product_id' => $this->product->id, 'product_slug' => $this->product->slug, 'product_name' => $this->product->name, 'quantity' => 100, 'unit' => 'kg']);
            $this->actingAs(User::where('email', 'orders.admin@ptikn.com')->firstOrFail())
                ->postJson('/api/v1/admin/quote-requests/'.$rfq->number.'/offers', ['currency' => 'IDR', 'lines' => [['productId' => $this->product->id, 'qty' => 100, 'unitPrice' => 150000]]])
                ->assertCreated();
            $offer = RfqOffer::where('quote_request_id', $rfq->id)->firstOrFail();
            $this->actingAs($this->buyer)->postJson('/api/v1/customer/requests/'.$rfq->number.'/offers/'.$offer->id.'/reject', ['reason' => 'Harga di atas anggaran'])->assertOk();
        });
    }

    public function test_sample_requests_mail_the_sample_list_or_orders_admins(): void
    {
        $this->assertRecipients(AdminMailRecipients::TYPE_SAMPLE_REQUESTS, 'orders', RequestSubmittedAdmin::class, function () {
            $this->postJson('/api/v1/sample-requests', $this->rfqPayload() + [
                'shippingSameAsCompany' => false,
                'shippingAddress' => ['countryCode' => 'ID', 'provinceCode' => '31', 'regencyCode' => '31.75', 'addressLine' => 'Gudang Cakung', 'postalCode' => '13910', 'lat' => -6.18, 'lng' => 106.93],
            ])->assertCreated();
        });
    }

    public function test_order_emails_mail_the_orders_list_or_orders_admins(): void
    {
        $this->assertRecipients(AdminMailRecipients::TYPE_ORDERS, 'orders', OrderPlacedAdmin::class, function () {
            $this->placeOrder($this->product, 25);
        });
        // Email customer tidak terpengaruh daftar penerima admin.
        Mail::assertQueued(OrderPlaced::class, fn ($mail) => $mail->hasTo($this->buyer->email));

        // Email order lain untuk admin (mis. permintaan penawaran ongkir) memakai daftar yang sama.
        Mail::fake();
        app(OrderNotifier::class)->freightRequested($this->placeOrder($this->product, 25));
        Mail::assertQueued(FreightRequestedAdmin::class, 2);
        Mail::assertQueued(FreightRequestedAdmin::class, fn ($mail) => $mail->hasTo('divisi@ptikn.com'));
        // Lonceng tetap ke akun bermodul orders.
        $this->assertGreaterThan(0, UserNotification::where('user_id', User::where('email', 'orders.admin@ptikn.com')->value('id'))->where('type', 'admin.order_placed')->count());
    }

    public function test_payment_emails_mail_the_payments_list_or_payments_admins(): void
    {
        $this->assertRecipients(AdminMailRecipients::TYPE_PAYMENTS, 'payments', PaymentReceived::class, function () {
            $this->uploadProof($this->placeOrder($this->product, 25));
        });
        // Daftar payments tidak dipakai email order.
        Mail::assertNotQueued(OrderPlacedAdmin::class, fn ($mail) => $mail->hasTo('divisi@ptikn.com'));
    }

    public function test_registrations_mail_the_customers_list_or_customers_admins(): void
    {
        $seq = 0;
        $this->assertRecipients(AdminMailRecipients::TYPE_CUSTOMERS, 'customers', CustomerRegisteredAdmin::class, function () use (&$seq) {
            $seq++;
            $this->fromFrontend()->postJson('/api/v1/auth/register', [
                'name' => 'Sari Dewi', 'email' => "sari{$seq}@pabrikcat.co.id", 'password' => 'Rahasia123', 'passwordConfirmation' => 'Rahasia123',
                'phone' => '081234567890', 'company' => 'PT Pabrik Cat', 'position' => 'Purchasing', 'taxId' => '01.234.567.8-901.000',
            ])->assertCreated();
            // Email tim dikirim setelah email pendaftar diverifikasi, bukan saat formulir dikirim.
            Mail::assertNotQueued(CustomerRegisteredAdmin::class);
            $registered = User::where('email', "sari{$seq}@pabrikcat.co.id")->firstOrFail();
            $registration = app(\App\Services\Account\RegistrationService::class);
            $this->assertTrue($registration->verify($registered, $registration->hashFor($registered)));
            $this->assertTrue($registration->verify($registered->fresh(), $registration->hashFor($registered))); // ulang: tanpa email kedua
        });
        Mail::assertQueued(VerifyEmail::class, fn ($mail) => $mail->hasTo('sari2@pabrikcat.co.id'));

        $customer = User::where('email', 'sari2@pabrikcat.co.id')->firstOrFail();
        $this->app->instance('mailer', (new \Illuminate\Mail\MailManager($this->app))->mailer());
        $html = (new CustomerRegisteredAdmin($customer))->render();
        foreach (['Halo,', 'Sari Dewi', 'PT Pabrik Cat', 'sari2@pabrikcat.co.id', '/admin/customers'] as $needle) {
            $this->assertStringContainsString($needle, $html);
        }
        $this->assertStringNotContainsString('Rahasia123', $html.serialize(new CustomerRegisteredAdmin($customer)));
    }

    // ---------------------------------------------------------------- aturan umum

    public function test_listed_address_of_an_admin_account_keeps_the_personal_greeting(): void
    {
        $manager = $this->adminWith(['news'], ['email' => 'manajer@ptikn.com', 'name' => 'Manajer Marketing']);
        $this->setList(AdminMailRecipients::TYPE_ORDERS, self::LIST);

        $recipients = app(AdminMailRecipients::class)->forType(AdminMailRecipients::TYPE_ORDERS);
        $this->assertSame(self::LIST, array_map(fn ($r) => $r->email, $recipients));
        $this->assertNull($recipients[0]->user);
        $this->assertSame($manager->id, $recipients[1]->user->id);
        $this->assertSame([], app(AdminMailRecipients::class)->forType('tidak-ada'));

        $order = $this->placeOrder($this->product, 25);
        $this->app->instance('mailer', (new \Illuminate\Mail\MailManager($this->app))->mailer());
        $this->assertStringContainsString('Halo Manajer Marketing,', (new OrderPlacedAdmin($order, $manager))->render());
        $plain = (new OrderPlacedAdmin($order))->render();
        $this->assertStringContainsString('Halo,', $plain);
        $this->assertStringContainsString('/admin/orders/'.$order->number, $plain);
        $this->assertSame('id', (new OrderPlacedAdmin($order))->locale);

        // Mailable antrean dengan alamat polos (admin null) tetap bisa diserialkan dan dipulihkan.
        $restored = unserialize(serialize(new OrderPlacedAdmin($order)));
        $this->assertInstanceOf(OrderPlacedAdmin::class, $restored);
        $this->assertNull($restored->admin);
        $this->assertSame($manager->id, unserialize(serialize(new OrderPlacedAdmin($order, $manager)))->admin->id);
    }

    public function test_one_failing_recipient_does_not_stop_the_others_or_the_request(): void
    {
        $this->setList(AdminMailRecipients::TYPE_WBS, self::LIST);
        $sent = [];
        $recipients = app(AdminMailRecipients::class);
        $recipients->deliver($recipients->forType(AdminMailRecipients::TYPE_WBS), function (?User $admin) use (&$sent) {
            $sent[] = true;
            if (count($sent) === 1) {
                throw new \RuntimeException('smtp down');
            }

            return new WbsReportAdmin('WBS-202612-0001', '-', $admin);
        }, 'wbs');

        $this->assertCount(2, $sent);
        Mail::assertQueued(WbsReportAdmin::class, 1);
    }

    // ---------------------------------------------------------------- pengaturan

    public function test_notify_settings_are_private_normalised_and_validated(): void
    {
        $admin = $this->adminWith(['settings']);

        $saved = $this->actingAs($admin)->putJson('/api/v1/admin/site-settings', ['notify' => [
            'orders' => [' Sales@PTIKN.com ', 'sales@ptikn.com', '', 'kabag.sales@ptikn.com'],
            'wbs' => 'audit@ptikn.com; Ketua.Audit@ptikn.com',
        ]])->assertOk();
        $this->assertSame(['sales@ptikn.com', 'kabag.sales@ptikn.com'], $saved->json('data.notify.orders'));
        $this->assertSame(['audit@ptikn.com', 'ketua.audit@ptikn.com'], $saved->json('data.notify.wbs'));
        $this->assertSame([], $saved->json('data.notify.payments'));
        $this->assertSame(['wbs', 'quote_requests', 'sample_requests', 'orders', 'payments', 'customers'], array_keys($saved->json('data.notify')));

        // Publik tidak pernah melihat grup notify.
        $public = $this->getJson('/api/v1/content/settings')->assertOk();
        $this->assertArrayNotHasKey('notify', $public->json('data'));
        $this->assertStringNotContainsString('sales@ptikn.com', $this->getJson('/api/v1/content/site')->getContent());

        // Alamat tidak valid dan lebih dari 10 alamat ditolak; tidak ada yang ditulis.
        $this->actingAs($admin)->putJson('/api/v1/admin/site-settings', ['notify' => ['orders' => ['ok@ptikn.com', 'bukan-email'], 'payments' => ['bayar@ptikn.com']]])
            ->assertStatus(422)->assertJsonValidationErrors(['notify.orders']);
        $this->assertSame([], app(SettingsService::class)->get('notify.payments'));
        $eleven = array_map(fn ($i) => "tim{$i}@ptikn.com", range(1, 11));
        $this->actingAs($admin)->putJson('/api/v1/admin/site-settings', ['notify' => ['customers' => $eleven]])
            ->assertStatus(422)->assertJsonValidationErrors(['notify.customers']);
        $this->actingAs($admin)->putJson('/api/v1/admin/site-settings', ['notify' => ['customers' => ['a' => ['b' => 1]]]])
            ->assertStatus(422)->assertJsonValidationErrors(['notify.customers']);
        // Tepat 10 alamat (ganda digabung) diterima; daftar kosong mengembalikan ke akun bermodul.
        $this->actingAs($admin)->putJson('/api/v1/admin/site-settings', ['notify' => ['customers' => array_merge(array_slice($eleven, 0, 10), ['TIM3@ptikn.com']), 'orders' => []]])
            ->assertOk()->assertJsonCount(10, 'data.notify.customers')->assertJsonPath('data.notify.orders', []);

        $this->actingAs($this->adminWith(['messages']))->putJson('/api/v1/admin/site-settings', ['notify' => ['orders' => ['x@ptikn.com']]])->assertForbidden();
    }
}
