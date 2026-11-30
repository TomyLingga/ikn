<?php

namespace Tests\Feature\Account;

use App\Models\User;
use App\Services\Account\CustomerPasswordService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

// Review 2026-11-30: customer yang mengganti kata sandinya sendiri (wajib ganti dari admin atau lewat profil) memutar
// remember_token dan mencabut sesi web + token Sanctum lain; sesi/token yang sedang dipakai tetap hidup.
class CustomerPasswordSessionsTest extends TestCase
{
    use RefreshDatabase;

    private const ADMIN_PASSWORD = 'GantiAdmin123';

    private function seedSessions(User $customer, User $other): void
    {
        foreach ([[$customer->id, 'lama-1'], [$customer->id, 'lama-2'], [$other->id, 'lain'], [null, 'tamu']] as [$userId, $id]) {
            DB::table('sessions')->insert(['id' => $id, 'user_id' => $userId, 'payload' => 'x', 'last_activity' => time()]);
        }
    }

    /** Sesi customer sesudah request: hanya sesi request itu sendiri (ditulis ulang handler database). */
    private function assertOnlyCurrentSessionLeft(User $customer): void
    {
        $ids = DB::table('sessions')->where('user_id', $customer->id)->pluck('id')->all();
        $this->assertCount(1, $ids);
        $this->assertNotContains('lama-1', $ids);
        $this->assertNotContains('lama-2', $ids);
        $this->assertSame(['lain', 'tamu'], DB::table('sessions')->whereIn('id', ['lain', 'tamu'])->orderBy('id')->pluck('id')->all());
    }

    public function test_required_change_revokes_other_sessions_tokens_and_remember_me(): void
    {
        Mail::fake();
        config(['session.driver' => 'database']);
        $customer = $this->customer(['email' => 'buyer@example.com']);
        $other = $this->customer(['email' => 'other@example.com']);
        $this->actingAs($this->adminWith(['customers']))
            ->putJson('/api/v1/admin/customers/'.$customer->id.'/password', ['password' => self::ADMIN_PASSWORD, 'passwordConfirmation' => self::ADMIN_PASSWORD])
            ->assertOk();
        $this->app['auth']->forgetGuards();

        // Sesudah admin menyetel kata sandi, customer masuk dari dua perangkat dan punya token API.
        $customer = $customer->fresh();
        $customer->createToken('mobile');
        $customer->createToken('cli');
        $other->createToken('mobile');
        $this->seedSessions($customer, $other);
        $remember = $customer->remember_token;

        $this->actingAs($customer)->fromFrontend()
            ->putJson('/api/v1/customer/password/required-change', ['password' => 'MilikSendiri45', 'passwordConfirmation' => 'MilikSendiri45'])
            ->assertOk()
            ->assertJsonPath('data.user.mustChangePassword', false);

        $fresh = $customer->fresh();
        $this->assertTrue(Hash::check('MilikSendiri45', $fresh->password));
        $this->assertNotSame($remember, $fresh->remember_token);
        $this->assertSame(0, $fresh->tokens()->count());
        $this->assertSame(1, $other->tokens()->count());
        $this->assertOnlyCurrentSessionLeft($customer);
    }

    public function test_profile_password_change_revokes_other_sessions_tokens_and_remember_me(): void
    {
        config(['session.driver' => 'database']);
        $customer = $this->customer(['email' => 'buyer@example.com']);
        $other = $this->customer(['email' => 'other@example.com']);
        $customer->createToken('mobile');
        $other->createToken('mobile');
        $this->seedSessions($customer, $other);
        $remember = $customer->remember_token;
        $resetToken = Password::broker()->createToken($customer);
        // Sesi browser yang dipakai request ini (cookie sesi menunjuk baris yang sudah ada).
        $currentId = str_repeat('c', 40);
        DB::table('sessions')->insert(['id' => $currentId, 'user_id' => $customer->id, 'payload' => base64_encode(serialize([])), 'last_activity' => time()]);

        $this->actingAs($customer)->fromFrontend()->withCredentials()->withCookie(config('session.cookie'), $currentId)
            ->putJson('/api/v1/customer/profile/password', ['currentPassword' => 'password', 'password' => 'ProfilBaru12', 'passwordConfirmation' => 'ProfilBaru12'])
            ->assertOk();

        $fresh = $customer->fresh();
        $this->assertTrue(Hash::check('ProfilBaru12', $fresh->password));
        $this->assertNotSame($remember, $fresh->remember_token);
        $this->assertSame(0, $fresh->tokens()->count());
        $this->assertSame(1, $other->tokens()->count());
        $this->assertFalse(Password::broker()->tokenExists($fresh, $resetToken));
        $this->assertOnlyCurrentSessionLeft($customer);
        $this->assertSame([$currentId], DB::table('sessions')->where('user_id', $customer->id)->pluck('id')->all());

        // Sesi yang sedang dipakai tetap masuk.
        $this->actingAs($fresh)->getJson('/api/v1/customer/profile')->assertOk();
    }

    public function test_the_token_used_for_the_change_survives(): void
    {
        $customer = $this->customer();
        $current = $customer->createToken('current')->accessToken;
        $customer->createToken('lama');
        $customer->createToken('lama-2');
        $customer->withAccessToken($current);

        $result = app(CustomerPasswordService::class)->changeOwnPassword($customer, 'TokenBaru123', null);

        $this->assertSame(2, $result['tokensRevoked']);
        $this->assertSame([$current->id], $customer->tokens()->pluck('id')->all());
    }

    public function test_current_session_id_is_kept_when_given(): void
    {
        config(['session.driver' => 'database']);
        $customer = $this->customer();
        $other = $this->customer();
        $this->seedSessions($customer, $other);

        $result = app(CustomerPasswordService::class)->changeOwnPassword($customer, 'SesiBaru123', 'lama-2');

        $this->assertSame(1, $result['sessionsRevoked']);
        $this->assertSame(['lama-2'], DB::table('sessions')->where('user_id', $customer->id)->pluck('id')->all());
        $this->assertSame(2, DB::table('sessions')->whereIn('id', ['lain', 'tamu'])->count());
    }
}
