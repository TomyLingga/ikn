<?php

namespace Tests\Feature\Account;

use App\Mail\Account\PasswordChangedByAdmin;
use App\Mail\Account\ResetPassword;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\Mailable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

// Admin mengatur ulang kata sandi customer (ASUMSI A-108).
class AdminCustomerPasswordTest extends TestCase
{
    use RefreshDatabase;

    private const NEW_PASSWORD = 'GantiAdmin123';

    private function setUrl(User $customer): string
    {
        return '/api/v1/admin/customers/'.$customer->id.'/password';
    }

    private function linkUrl(User $customer): string
    {
        return '/api/v1/admin/customers/'.$customer->id.'/password-reset-link';
    }

    // Mail::fake menggantikan mailer sehingga Mailable::render tidak bisa dipakai; render view-nya langsung.
    private function html(Mailable $mail): string
    {
        $mail->build();
        $previous = app()->getLocale();
        app()->setLocale($mail->locale);
        $html = view($mail->view, $mail->buildViewData())->render();
        app()->setLocale($previous);

        return $html;
    }

    private function body(string $password = self::NEW_PASSWORD, ?string $confirm = null): array
    {
        return ['password' => $password, 'passwordConfirmation' => $confirm ?? $password];
    }

    public function test_only_admins_with_customers_module_or_super_admin_can_use_both_actions(): void
    {
        Mail::fake();
        $customer = $this->customer(['email' => 'buyer@example.com']);

        foreach ([$this->adminWith(['news', 'orders']), $this->customer()] as $user) {
            $this->app['auth']->forgetGuards();
            $this->actingAs($user)->putJson($this->setUrl($customer), $this->body())->assertStatus(403);
            $this->actingAs($user)->postJson($this->linkUrl($customer))->assertStatus(403);
        }

        $this->app['auth']->forgetGuards();
        $this->putJson($this->setUrl($customer), $this->body())->assertStatus(401);

        Mail::assertNothingQueued();
        $this->assertTrue(Hash::check('password', $customer->fresh()->password));

        $this->app['auth']->forgetGuards();
        $this->actingAs($this->adminWith(['customers']))->putJson($this->setUrl($customer), $this->body())->assertOk();

        $this->app['auth']->forgetGuards();
        $this->actingAs($this->superAdmin())->postJson($this->linkUrl($customer))->assertOk();
    }

    public function test_admin_accounts_are_out_of_scope(): void
    {
        $admin = $this->adminWith(['customers']);
        $other = $this->adminWith(['news']);

        $this->actingAs($admin)->putJson($this->setUrl($other), $this->body())->assertStatus(404);
        $this->actingAs($admin)->postJson($this->linkUrl($other))->assertStatus(404);
        $this->actingAs($admin)->putJson('/api/v1/admin/customers/999999/password', $this->body())->assertStatus(404);
        $this->assertTrue(Hash::check('password', $other->fresh()->password));
    }

    public function test_new_password_follows_registration_rules(): void
    {
        Mail::fake();
        $customer = $this->customer();
        $admin = $this->adminWith(['customers']);

        $this->actingAs($admin)->putJson($this->setUrl($customer), [])
            ->assertStatus(422)->assertJsonValidationErrors(['password', 'passwordConfirmation']);
        $this->actingAs($admin)->putJson($this->setUrl($customer), $this->body('hurufsaja1'))
            ->assertStatus(422)->assertJsonValidationErrors(['password']);
        $this->actingAs($admin)->putJson($this->setUrl($customer), $this->body('Pendek1'))
            ->assertStatus(422)->assertJsonValidationErrors(['password']);
        $this->actingAs($admin)->putJson($this->setUrl($customer), $this->body(self::NEW_PASSWORD, 'GantiAdmin124'))
            ->assertStatus(422)->assertJsonValidationErrors(['password']);

        Mail::assertNothingQueued();
        $this->assertTrue(Hash::check('password', $customer->fresh()->password));
        $this->assertSame(0, AuditLog::count());
    }

    public function test_set_password_revokes_sessions_tokens_and_remember_me_and_notifies_without_password(): void
    {
        Mail::fake();
        config(['session.driver' => 'database']);

        $customer = $this->customer(['email' => 'buyer@example.com', 'locale' => 'en']);
        $other = $this->customer(['email' => 'other@example.com']);
        $admin = $this->adminWith(['customers'], ['name' => 'Admin Customer']);
        $oldRemember = $customer->remember_token;

        $customer->createToken('mobile');
        $customer->createToken('cli');
        $other->createToken('mobile');
        foreach ([[$customer->id, 'a'], [$customer->id, 'b'], [$other->id, 'c'], [null, 'd']] as [$userId, $id]) {
            DB::table('sessions')->insert(['id' => $id, 'user_id' => $userId, 'payload' => 'x', 'last_activity' => time()]);
        }
        $resetToken = Password::broker()->createToken($customer);

        $response = $this->actingAs($admin)->putJson($this->setUrl($customer), $this->body())
            ->assertOk()
            ->assertJsonPath('data.ok', true)
            ->assertJsonPath('data.sessionsRevoked', 2)
            ->assertJsonPath('data.tokensRevoked', 2)
            ->assertJsonStructure(['message']);
        $this->assertStringNotContainsString(self::NEW_PASSWORD, $response->getContent());

        $fresh = $customer->fresh();
        $this->assertTrue(Hash::check(self::NEW_PASSWORD, $fresh->password));
        $this->assertNotSame($oldRemember, $fresh->remember_token);
        $this->assertSame(0, $fresh->tokens()->count());
        $this->assertSame(1, $other->tokens()->count());
        $this->assertSame(['c', 'd'], DB::table('sessions')->orderBy('id')->pluck('id')->all());
        // Tautan reset lama tidak berlaku lagi.
        $this->assertFalse(Password::broker()->tokenExists($fresh, $resetToken));

        Mail::assertQueued(PasswordChangedByAdmin::class, function (PasswordChangedByAdmin $mail) {
            $html = $this->html($mail);

            return $mail->hasTo('buyer@example.com')
                && str_contains($html, 'changed the password of your account (buyer@example.com)')
                && ! str_contains($html, self::NEW_PASSWORD);
        });
        Mail::assertNotQueued(ResetPassword::class);

        $log = AuditLog::where('action', 'PUT api/v1/admin/customers/{customer}/password')->sole();
        $this->assertSame($admin->id, $log->user_id);
        $this->assertSame('User', $log->subject_type);
        $this->assertSame($customer->id, (int) $log->subject_id);
        $this->assertNotNull($log->created_at);
        $this->assertStringNotContainsString(self::NEW_PASSWORD, json_encode($log->getAttributes()));
        $this->assertArrayNotHasKey('password', $log->after);
        $this->assertArrayNotHasKey('passwordConfirmation', $log->after);

        // Kata sandi lama ditolak, kata sandi baru bisa dipakai login.
        $this->app['auth']->forgetGuards();
        $this->fromFrontend()->postJson('/api/v1/auth/login', ['email' => 'buyer@example.com', 'password' => 'password'])->assertStatus(422);
        $this->fromFrontend()->postJson('/api/v1/auth/login', ['email' => 'buyer@example.com', 'password' => self::NEW_PASSWORD])
            ->assertOk()->assertJsonPath('data.user.id', $customer->id);
    }

    public function test_reset_link_uses_the_normal_broker_flow_and_is_usable(): void
    {
        Mail::fake();
        $customer = $this->customer(['email' => 'buyer@example.com', 'status' => User::STATUS_PENDING]);
        $admin = $this->adminWith(['customers']);

        $this->actingAs($admin)->postJson($this->linkUrl($customer))
            ->assertOk()
            ->assertJsonPath('data.ok', true)
            ->assertJsonPath('data.sentTo', 'buyer@example.com')
            ->assertJsonPath('data.expiresInMinutes', 60);

        $token = null;
        Mail::assertQueued(ResetPassword::class, function (ResetPassword $mail) use (&$token) {
            $token = $mail->token;

            return $mail->hasTo('buyer@example.com') && $mail->byAdmin
                && str_contains($this->html($mail), 'Admin PT Industri Karet Nusantara mengirimkan tautan ini');
        });
        $this->assertDatabaseHas('password_resets', ['email' => 'buyer@example.com']);
        $this->assertTrue(Hash::check('password', $customer->fresh()->password)); // kata sandi lama tetap berlaku

        // Broker menahan pengiriman ulang dalam 60 detik.
        $this->actingAs($admin)->postJson($this->linkUrl($customer))
            ->assertStatus(429)->assertJsonPath('code', 'TOO_MANY_REQUESTS');
        Mail::assertQueued(ResetPassword::class, 1);

        $this->assertSame(1, AuditLog::where('action', 'POST api/v1/admin/customers/{customer}/password-reset-link')->where('subject_id', $customer->id)->count());

        $this->app['auth']->forgetGuards();
        $this->postJson('/api/v1/auth/password/reset', [
            'token' => $token, 'email' => 'buyer@example.com', 'password' => 'BaruAman123', 'passwordConfirmation' => 'BaruAman123',
        ])->assertOk();
        $this->assertTrue(Hash::check('BaruAman123', $customer->fresh()->password));
    }

    public function test_reset_link_and_set_password_work_for_inactive_and_rejected_customers(): void
    {
        Mail::fake();
        $admin = $this->adminWith(['customers']);
        $inactive = $this->customer(['status' => User::STATUS_INACTIVE]);
        $rejected = $this->customer(['status' => User::STATUS_REJECTED]);

        $this->actingAs($admin)->postJson($this->linkUrl($inactive))->assertOk();
        $this->actingAs($admin)->putJson($this->setUrl($rejected), $this->body())->assertOk();
        // Status tidak berubah: login tetap ditolak sampai admin mengaktifkan akun.
        $this->assertSame(User::STATUS_REJECTED, $rejected->fresh()->status);
        Mail::assertQueued(ResetPassword::class, 1);
        Mail::assertQueued(PasswordChangedByAdmin::class, 1);
    }

    public function test_both_endpoints_are_rate_limited_per_admin_and_customer(): void
    {
        Mail::fake();
        $admin = $this->adminWith(['customers']);
        $customer = $this->customer();
        $another = $this->customer();

        for ($i = 0; $i < 5; $i++) {
            $this->actingAs($admin)->putJson($this->setUrl($customer), $this->body())->assertOk();
        }
        $this->actingAs($admin)->putJson($this->setUrl($customer), $this->body())
            ->assertStatus(429)->assertJsonPath('code', 'TOO_MANY_REQUESTS');
        $this->actingAs($admin)->postJson($this->linkUrl($customer))->assertStatus(429);

        // Customer lain masih bisa dilayani admin yang sama.
        $this->actingAs($admin)->putJson($this->setUrl($another), $this->body())->assertOk();
    }

    // ---- Wajib ganti kata sandi saat masuk berikutnya ----

    public function test_require_change_flag_defaults_on_is_audited_and_mentioned_in_email(): void
    {
        Mail::fake();
        $admin = $this->adminWith(['customers']);
        $flagged = $this->customer(['email' => 'flag@example.com']);
        $free = $this->customer(['email' => 'free@example.com']);

        $this->actingAs($admin)->putJson($this->setUrl($flagged), $this->body())
            ->assertOk()->assertJsonPath('data.mustChangePassword', true);
        $this->actingAs($admin)->putJson($this->setUrl($free), $this->body() + ['requireChange' => false])
            ->assertOk()->assertJsonPath('data.mustChangePassword', false);
        $this->actingAs($admin)->putJson($this->setUrl($free), $this->body() + ['requireChange' => 'ya'])
            ->assertStatus(422)->assertJsonValidationErrors(['requireChange']);

        $this->assertTrue($flagged->fresh()->must_change_password);
        $this->assertFalse($free->fresh()->must_change_password);

        Mail::assertQueued(PasswordChangedByAdmin::class, fn (PasswordChangedByAdmin $mail) => $mail->hasTo('flag@example.com')
            && $mail->mustChange && str_contains($this->html($mail), 'diminta membuat kata sandi baru'));
        Mail::assertQueued(PasswordChangedByAdmin::class, fn (PasswordChangedByAdmin $mail) => $mail->hasTo('free@example.com')
            && ! $mail->mustChange && ! str_contains($this->html($mail), 'diminta membuat kata sandi baru'));

        $log = AuditLog::where('subject_id', $free->id)->where('action', 'PUT api/v1/admin/customers/{customer}/password')->sole();
        $this->assertFalse($log->after['requireChange']);
        $this->assertStringNotContainsString(self::NEW_PASSWORD, json_encode($log->after));
    }

    public function test_flagged_customer_can_log_in_but_only_reach_password_change_me_and_logout(): void
    {
        Mail::fake();
        $customer = $this->customer(['email' => 'buyer@example.com']);
        $this->actingAs($this->adminWith(['customers']))->putJson($this->setUrl($customer), $this->body())->assertOk();
        $this->app['auth']->forgetGuards();

        // Login berhasil dan memberi tahu FE untuk mengarahkan ke halaman ganti kata sandi.
        $this->fromFrontend()->postJson('/api/v1/auth/login', ['email' => 'buyer@example.com', 'password' => self::NEW_PASSWORD])
            ->assertOk()->assertJsonPath('data.user.mustChangePassword', true);
        $this->app['auth']->forgetGuards();

        $customer = $customer->fresh();
        foreach ([
            ['GET', '/api/v1/customer/profile'],
            ['GET', '/api/v1/customer/orders'],
            ['GET', '/api/v1/customer/badges'],
            ['GET', '/api/v1/customer/addresses'],
            ['GET', '/api/v1/customer/notifications'],
            ['POST', '/api/v1/cart/quote'],
        ] as [$method, $uri]) {
            $this->actingAs($customer)->json($method, $uri)
                ->assertStatus(403)
                ->assertJsonPath('code', 'PASSWORD_CHANGE_REQUIRED');
        }

        $this->actingAs($customer)->getJson('/api/v1/auth/me')
            ->assertOk()->assertJsonPath('data.user.mustChangePassword', true);
        $this->actingAs($customer)->getJson('/api/v1/ping')->assertOk(); // rute publik tidak terpengaruh
        $this->actingAs($customer)->postJson('/api/v1/auth/logout')->assertOk();
    }

    public function test_required_change_must_differ_and_clears_the_flag(): void
    {
        Mail::fake();
        $customer = $this->customer();
        $this->actingAs($this->adminWith(['customers']))->putJson($this->setUrl($customer), $this->body())->assertOk();
        $this->app['auth']->forgetGuards();
        $customer = $customer->fresh();
        $url = '/api/v1/customer/password/required-change';

        $this->actingAs($customer)->putJson($url, $this->body())
            ->assertStatus(422)->assertJsonValidationErrors(['password']);
        $this->actingAs($customer)->putJson($url, $this->body('lemah'))
            ->assertStatus(422)->assertJsonValidationErrors(['password']);
        $this->actingAs($customer)->putJson($url, $this->body('MilikSendiri45', 'MilikSendiri46'))
            ->assertStatus(422)->assertJsonValidationErrors(['password']);
        $this->assertTrue($customer->fresh()->must_change_password);

        $this->actingAs($customer)->putJson($url, $this->body('MilikSendiri45'))
            ->assertOk()->assertJsonPath('data.user.mustChangePassword', false);

        $fresh = $customer->fresh();
        $this->assertFalse($fresh->must_change_password);
        $this->assertTrue(Hash::check('MilikSendiri45', $fresh->password));

        $this->app['auth']->forgetGuards();
        $this->actingAs($fresh)->getJson('/api/v1/customer/profile')->assertOk();
        // Tanpa kewajiban, rute ini tertutup (tidak bisa dipakai untuk ganti kata sandi tanpa kata sandi lama).
        $this->actingAs($fresh)->putJson($url, $this->body('LainLagi789'))
            ->assertStatus(409)->assertJsonPath('code', 'PASSWORD_CHANGE_NOT_REQUIRED');
        $this->assertTrue(Hash::check('MilikSendiri45', $fresh->fresh()->password));
    }

    public function test_profile_password_change_and_reset_link_also_clear_the_flag(): void
    {
        Mail::fake();
        $admin = $this->adminWith(['customers']);
        $viaProfile = $this->customer();
        $viaReset = $this->customer(['email' => 'reset@example.com']);
        foreach ([$viaProfile, $viaReset] as $c) {
            $this->actingAs($admin)->putJson($this->setUrl($c), $this->body())->assertOk();
        }
        $this->app['auth']->forgetGuards();

        $this->actingAs($viaProfile->fresh())->putJson('/api/v1/customer/profile/password', [
            'currentPassword' => self::NEW_PASSWORD, 'password' => 'ProfilBaru12', 'passwordConfirmation' => 'ProfilBaru12',
        ])->assertOk();
        $this->assertFalse($viaProfile->fresh()->must_change_password);

        $this->app['auth']->forgetGuards();
        $token = Password::broker()->createToken($viaReset->fresh());
        $reset = fn (string $pw) => $this->postJson('/api/v1/auth/password/reset', [
            'token' => $token, 'email' => 'reset@example.com', 'password' => $pw, 'passwordConfirmation' => $pw,
        ]);
        $reset(self::NEW_PASSWORD)->assertStatus(422)->assertJsonValidationErrors(['password']);
        $this->assertTrue($viaReset->fresh()->must_change_password);
        $reset('ResetBaru123')->assertOk();
        $this->assertFalse($viaReset->fresh()->must_change_password);
    }
}
