<?php

namespace Tests\Feature\Requests;

use App\Mail\Requests\ContactMessageAdmin;
use App\Models\ContactCategory;
use App\Models\ContactMessage;
use App\Models\UserNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

// Tindak lanjut pesan kontak (new|in_progress|done) dan notifikasi admin modul messages.
class ContactFollowUpTest extends TestCase
{
    use RefreshDatabase;

    /** Ganti pengguna di tengah test: guard sanctum menyimpan pengguna sebelumnya, jadi dilupakan dulu. */
    public function actingAs($user, $guard = null)
    {
        $this->app['auth']->forgetGuards();

        return parent::actingAs($user, $guard);
    }

    public function test_new_contact_message_notifies_admins_with_messages_module(): void
    {
        Mail::fake();
        $inbox = $this->adminWith(['messages']);
        $sales = $this->adminWith(['orders']);

        $this->postJson('/api/v1/contact', ['name' => 'Maria', 'email' => 'maria@contoh.com', 'subject' => 'Distributor', 'message' => 'Halo', 'categoryId' => ContactCategory::fallback()->id])
            ->assertCreated();

        Mail::assertQueued(ContactMessageAdmin::class, fn ($mail) => $mail->hasTo($inbox->email));
        Mail::assertNotQueued(ContactMessageAdmin::class, fn ($mail) => $mail->hasTo($sales->email));
        $this->assertSame(1, UserNotification::where('user_id', $inbox->id)->where('type', 'admin.contact_message_new')->count());
        $this->assertSame('new', ContactMessage::firstOrFail()->status);
        $this->assertSame(1, $this->actingAs($inbox)->getJson('/api/v1/admin/badges')->json('data.contactMessages'));

        $this->app->instance('mailer', (new \Illuminate\Mail\MailManager($this->app))->mailer());
        $html = (new ContactMessageAdmin(ContactMessage::firstOrFail(), $inbox))->render();
        $this->assertStringContainsString('Distributor', $html);
    }

    public function test_status_change_filter_and_counts(): void
    {
        $admin = $this->adminWith(['messages']);
        $a = ContactMessage::create(['type' => 'contact', 'name' => 'A', 'email' => 'a@x.com', 'message' => 'm']);
        ContactMessage::create(['type' => 'contact', 'name' => 'B', 'email' => 'b@x.com', 'message' => 'm']);

        $this->actingAs($admin)->putJson('/api/v1/admin/contact-messages/'.$a->id.'/status', ['status' => 'in_progress', 'note' => 'Dihubungi lewat telepon'])
            ->assertOk()
            ->assertJsonPath('data.status', 'in_progress')
            ->assertJsonPath('data.statusNote', 'Dihubungi lewat telepon')
            ->assertJsonPath('data.statusChangedBy.id', $admin->id);
        $this->assertNotNull($a->fresh()->read_at);

        $this->actingAs($admin)->putJson('/api/v1/admin/contact-messages/'.$a->id.'/status', ['status' => 'closed'])->assertStatus(422);

        $list = $this->actingAs($admin)->getJson('/api/v1/admin/contact-messages?status=new')->assertOk();
        $this->assertSame(1, $list->json('meta.total'));
        $this->assertSame(['new' => 1, 'in_progress' => 1, 'done' => 0], $list->json('meta.counts'));

        $this->actingAs($admin)->getJson('/api/v1/admin/contact-messages/'.$a->id)->assertOk()->assertJsonPath('data.name', 'A');
        $this->actingAs($this->adminWith(['orders']))->putJson('/api/v1/admin/contact-messages/'.$a->id.'/status', ['status' => 'done'])->assertForbidden();
    }

    public function test_migration_maps_read_messages_to_done(): void
    {
        require_once base_path('database/migrations/2026_11_30_000140_add_follow_up_status_to_contact_messages_table.php');
        $migration = new \AddFollowUpStatusToContactMessagesTable();
        $migration->down();

        DB::table('contact_messages')->insert([
            ['type' => 'contact', 'name' => 'Lama dibaca', 'email' => 'a@x.com', 'message' => 'm', 'read_at' => now(), 'created_at' => now(), 'updated_at' => now()],
            ['type' => 'contact', 'name' => 'Lama baru', 'email' => 'b@x.com', 'message' => 'm', 'read_at' => null, 'created_at' => now(), 'updated_at' => now()],
        ]);

        $migration->up();

        $this->assertSame('done', DB::table('contact_messages')->where('name', 'Lama dibaca')->value('status'));
        $this->assertSame('new', DB::table('contact_messages')->where('name', 'Lama baru')->value('status'));
    }
}
