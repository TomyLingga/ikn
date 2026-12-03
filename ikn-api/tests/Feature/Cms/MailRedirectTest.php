<?php

namespace Tests\Feature\Cms;

use App\Models\ContactCategory;
use App\Services\Cms\SettingsService;
use App\Services\Mail\MailConfigurator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\Events\MessageSent;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

/**
 * Pengalihan uji email (mail.redirect_to, ASUMSI A-116): selagi terisi, semua email keluar (customer dan admin,
 * langsung maupun lewat antrean, juga email uji) hanya dikirim ke alamat itu dan cc/bcc dibuang. Memakai mailer
 * asli (transport array), bukan Mail::fake, karena pengalihan terjadi di mailer.
 */
class MailRedirectTest extends TestCase
{
    use RefreshDatabase;

    /** @var \Swift_Message[] */
    private array $sent = [];

    protected function setUp(): void
    {
        parent::setUp();
        Event::listen(MessageSent::class, function (MessageSent $event) {
            $this->sent[] = $event->message;
        });
    }

    /** @return string[][] daftar alamat tujuan tiap email yang terkirim */
    private function recipients(): array
    {
        return array_map(fn ($message) => array_keys((array) $message->getTo()), $this->sent);
    }

    private function register(string $email): void
    {
        $this->fromFrontend()->postJson('/api/v1/auth/register', [
            'name' => 'Sari Dewi', 'email' => $email, 'password' => 'Rahasia123', 'passwordConfirmation' => 'Rahasia123',
            'phone' => '081234567890', 'company' => 'PT Pabrik Cat', 'position' => 'Purchasing', 'taxId' => '01.234.567.8-901.000',
        ])->assertCreated();
    }

    public function test_redirect_setting_is_private_and_validated(): void
    {
        // Admin biasa bermodul settings tidak boleh mengubah grup mail (bisa membelokkan email reset kata sandi akun
        // lain); mengirim nilai yang sama dengan yang tersimpan tetap boleh agar form pengaturan lain bisa disimpan.
        $plain = $this->adminWith(['settings']);
        $this->actingAs($plain)->putJson('/api/v1/admin/site-settings', ['mail' => ['redirect_to' => 'saya@ptikn.com']])
            ->assertStatus(403)->assertJsonPath('code', 'FORBIDDEN');
        $this->actingAs($plain)->putJson('/api/v1/admin/site-settings', ['mail' => ['host' => 'smtp.jahat.test']])->assertStatus(403);
        $this->actingAs($plain)->putJson('/api/v1/admin/site-settings', ['mail' => ['redirect_to' => '', 'mode' => 'server'], 'company' => ['name' => 'PT IKN']])
            ->assertOk();
        $this->assertSame('', (string) app(SettingsService::class)->get('mail.redirect_to'));

        $admin = $this->superAdmin();

        $this->actingAs($admin)->putJson('/api/v1/admin/site-settings', ['mail' => ['redirect_to' => 'bukan-email']])
            ->assertStatus(422)->assertJsonValidationErrors(['mail.redirect_to']);
        $this->actingAs($admin)->putJson('/api/v1/admin/site-settings', ['mail' => ['redirect_to' => ' Demo@PTIKN.com ']])
            ->assertOk()->assertJsonPath('data.mail.redirect_to', 'demo@ptikn.com');
        $this->assertArrayNotHasKey('mail', $this->getJson('/api/v1/content/settings')->json('data'));

        $configurator = app(MailConfigurator::class);
        $configurator->refresh();
        $this->assertSame('demo@ptikn.com', $configurator->redirectTarget());
        $this->assertSame('demo@ptikn.com', config('mail.redirect_to'));

        // Dikosongkan: config kembali ke nilai .env (tanpa alamat global) dalam proses yang sama.
        $this->actingAs($admin)->putJson('/api/v1/admin/site-settings', ['mail' => ['redirect_to' => '']])->assertOk()->assertJsonPath('data.mail.redirect_to', '');
        $configurator->refresh();
        $this->assertNull($configurator->redirectTarget());
    }

    public function test_every_outgoing_email_is_delivered_only_to_the_redirect_address(): void
    {
        $this->adminWith(['customers'], ['email' => 'cs.admin@ptikn.com']);
        $category = ContactCategory::fallback();
        $category->update(['emails' => ['umum@ptikn.com', 'humas@ptikn.com']]);

        // Tanpa pengalihan: penerima asli.
        $this->postJson('/api/v1/contact', ['name' => 'Maria', 'email' => 'maria@contoh.com', 'message' => 'Halo', 'categoryId' => $category->id])->assertCreated();
        $this->assertEqualsCanonicalizing([['umum@ptikn.com'], ['humas@ptikn.com']], $this->recipients());

        // Dengan pengalihan: email admin (alamat kategori, akun admin) dan email customer (verifikasi) semua ke satu alamat.
        $this->sent = [];
        app(SettingsService::class)->update(['mail' => ['redirect_to' => 'demo@ptikn.com']]);
        $this->postJson('/api/v1/contact', ['name' => 'Maria', 'email' => 'maria@contoh.com', 'message' => 'Halo', 'categoryId' => $category->id])->assertCreated();
        $this->register('sari@pabrikcat.co.id');

        $this->assertCount(3, $this->sent); // 2 alamat kategori + verifikasi email customer
        $originals = [];
        foreach ($this->sent as $message) {
            $this->assertSame(['demo@ptikn.com'], array_keys((array) $message->getTo()));
            $this->assertEmpty($message->getCc());
            $this->assertEmpty($message->getBcc());
            // Penerima asli tertulis di judul dan header agar penguji tahu email itu untuk siapa.
            $this->assertMatchesRegularExpression('/^\[Uji, untuk: [^\]]+\] /', $message->getSubject());
            $originals[] = $message->getHeaders()->get('X-Original-To')->getFieldBody();
        }
        $this->assertEqualsCanonicalizing(['umum@ptikn.com', 'humas@ptikn.com', 'sari@pabrikcat.co.id'], $originals);

        // Dimatikan lagi: penerima asli kembali, tanpa restart proses.
        $this->sent = [];
        app(SettingsService::class)->update(['mail' => ['redirect_to' => '']]);
        $this->register('budi@pabrikcat.co.id');
        $this->assertSame([['budi@pabrikcat.co.id']], $this->recipients());
        $this->assertStringNotContainsString('[Uji', $this->sent[0]->getSubject());
    }

    public function test_test_mail_follows_the_redirect_and_reports_the_real_recipient(): void
    {
        $admin = $this->adminWith(['settings']);

        // Pengalihan dari isian form (belum disimpan).
        $this->actingAs($admin)->postJson('/api/v1/admin/site-settings/mail-test', ['to' => 'it@ptikn.com', 'mail' => ['mode' => 'server', 'redirect_to' => 'Demo@ptikn.com']])
            ->assertOk()
            ->assertJsonPath('data.to', 'demo@ptikn.com')
            ->assertJsonPath('data.requestedTo', 'it@ptikn.com')
            ->assertJsonPath('data.redirected', true);
        $this->assertSame([['demo@ptikn.com']], $this->recipients());
        $this->assertDatabaseMissing('settings', ['key' => 'mail.redirect_to', 'value' => json_encode('demo@ptikn.com')]);
        $this->assertNull(app(MailConfigurator::class)->redirectTarget()); // kembali ke pengaturan tersimpan

        // Tanpa pengalihan: ke alamat yang diminta.
        $this->sent = [];
        $this->actingAs($admin)->postJson('/api/v1/admin/site-settings/mail-test', ['to' => 'it@ptikn.com'])
            ->assertOk()->assertJsonPath('data.to', 'it@ptikn.com')->assertJsonPath('data.redirected', false);
        $this->assertSame([['it@ptikn.com']], $this->recipients());

        // Pengalihan tersimpan berlaku untuk email uji tanpa `mail` di body.
        $this->sent = [];
        app(SettingsService::class)->update(['mail' => ['redirect_to' => 'demo@ptikn.com']]);
        $this->actingAs($admin)->postJson('/api/v1/admin/site-settings/mail-test', ['to' => 'it@ptikn.com'])
            ->assertOk()->assertJsonPath('data.to', 'demo@ptikn.com')->assertJsonPath('data.redirected', true);
        $this->assertSame([['demo@ptikn.com']], $this->recipients());
        $this->actingAs($admin)->postJson('/api/v1/admin/site-settings/mail-test', ['to' => 'it@ptikn.com', 'mail' => ['redirect_to' => 'bukan-email']])
            ->assertStatus(422)->assertJsonValidationErrors(['mail.redirect_to']);
    }
}
