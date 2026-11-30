<?php

namespace Tests\Feature\Messaging;

use App\Models\ChatConversation;
use App\Models\ChatMessage;
use App\Models\Media;
use App\Models\Setting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

// ASUMSI A-104: lampiran chat (gambar jpg/png/webp atau PDF, satu per pesan) untuk customer, tamu, dan admin.
class ChatAttachmentTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('private');
    }

    public function test_customer_and_admin_send_attachments_and_access_is_limited(): void
    {
        $customer = $this->customer(['name' => 'Budi']);
        $admin = $this->adminWith(['chat']);

        // Isi kosong tanpa berkas → 422; berkas saja boleh.
        $this->actingAs($customer)->post('/api/v1/customer/chat/messages', ['body' => ''], ['Accept' => 'application/json'])
            ->assertStatus(422)->assertJsonValidationErrors(['body']);
        $sent = $this->actingAs($customer)->post('/api/v1/customer/chat/messages', ['file' => UploadedFile::fake()->image('sampel.jpg', 640, 480)], ['Accept' => 'application/json'])
            ->assertStatus(201)
            ->assertJsonPath('data.message.body', '')
            ->assertJsonPath('data.message.attachment.kind', 'image')
            ->assertJsonPath('data.message.attachment.originalName', 'sampel.jpg')
            ->assertJsonPath('data.message.attachment.width', 640)
            ->json('data.message');
        $media = Media::findOrFail($sent['attachment']['mediaId']);
        $this->assertSame(Media::DISK_PRIVATE, $media->disk);
        $this->assertSame('chat-attachments', $media->collection);
        $this->assertStringEndsWith('/api/v1/files/'.$media->id, $sent['attachment']['url']);
        $conversation = ChatConversation::first();
        $this->assertSame('Lampiran: sampel.jpg', $conversation->last_message_preview);

        // Teks + PDF; jenis lain ditolak 415.
        $this->actingAs($customer)->post('/api/v1/customer/chat/messages', ['body' => 'Spesifikasi kami', 'file' => UploadedFile::fake()->create('spek.pdf', 120, 'application/pdf')], ['Accept' => 'application/json'])
            ->assertStatus(201)->assertJsonPath('data.message.attachment.kind', 'pdf')->assertJsonPath('data.message.body', 'Spesifikasi kami');
        $this->actingAs($customer)->post('/api/v1/customer/chat/messages', ['file' => UploadedFile::fake()->create('rekap.xlsx', 10, 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet')], ['Accept' => 'application/json'])
            ->assertStatus(415);
        $this->actingAs($customer)->post('/api/v1/customer/chat/messages', ['file' => UploadedFile::fake()->image('anim.gif')], ['Accept' => 'application/json'])
            ->assertStatus(415);

        // Admin melihat lampiran di utas dan membalas dengan berkas.
        $this->actingAs($admin)->getJson('/api/v1/admin/chats/'.$conversation->id)
            ->assertOk()->assertJsonPath('data.messages.0.attachment.mediaId', $media->id)->assertJsonPath('data.attachmentMaxKb', 5120);
        $reply = $this->actingAs($admin)->post('/api/v1/admin/chats/'.$conversation->id.'/messages', ['file' => UploadedFile::fake()->create('penawaran.pdf', 200, 'application/pdf')], ['Accept' => 'application/json'])
            ->assertStatus(201)->assertJsonPath('data.message.attachment.kind', 'pdf')->json('data.message.attachment.mediaId');

        // Akses berkas: customer pemilik + admin bermodul chat; customer lain dan admin tanpa modul chat ditolak.
        $this->app['auth']->forgetGuards();
        $this->actingAs($customer)->fromFrontend()->get('/api/v1/files/'.$media->id)->assertOk();
        $this->actingAs($customer)->fromFrontend()->get('/api/v1/files/'.$reply)->assertOk();
        $this->app['auth']->forgetGuards();
        $this->actingAs($admin)->fromFrontend()->get('/api/v1/files/'.$media->id)->assertOk();
        $this->app['auth']->forgetGuards();
        $this->actingAs($this->customer(['email' => 'lain@example.com']))->fromFrontend()->get('/api/v1/files/'.$media->id)->assertStatus(403);
        $this->app['auth']->forgetGuards();
        $this->actingAs($this->adminWith(['orders']))->fromFrontend()->get('/api/v1/files/'.$media->id)->assertStatus(403);
        $this->app['auth']->forgetGuards();
        $this->actingAs($this->superAdmin())->fromFrontend()->get('/api/v1/files/'.$media->id)->assertOk();

        // Ditarik: lampiran hilang dari API kedua pihak; berkas tetap ada; lawan bicara tidak bisa membukanya lagi.
        $this->app['auth']->forgetGuards();
        $this->actingAs($customer)->postJson('/api/v1/customer/chat/messages/'.$sent['id'].'/retract')
            ->assertOk()->assertJsonPath('data.message.retracted', true)->assertJsonPath('data.message.attachment', null);
        Storage::disk('private')->assertExists($media->path);
        $this->assertDatabaseHas('media', ['id' => $media->id]);
        $this->app['auth']->forgetGuards();
        $this->actingAs($admin)->getJson('/api/v1/admin/chats/'.$conversation->id)->assertOk()->assertJsonPath('data.messages.0.attachment', null);
        $this->actingAs($admin)->fromFrontend()->get('/api/v1/files/'.$media->id)->assertStatus(403);
        $this->app['auth']->forgetGuards();
        $this->actingAs($customer)->fromFrontend()->get('/api/v1/files/'.$media->id)->assertOk();

        // Lampiran chat tidak bisa dihapus lewat media library (masih dirujuk pesan).
        $this->app['auth']->forgetGuards();
        $this->actingAs($this->adminWith(['media']))->deleteJson('/api/v1/admin/media/'.$media->id)->assertStatus(409);
    }

    public function test_size_limit_comes_from_the_setting_and_is_published_in_upload_limits(): void
    {
        $customer = $this->customer();

        $kb = $this->getJson('/api/v1/upload-limits')->assertOk()->json('data.chatKb');
        $this->assertTrue($kb > 0 && $kb <= 5120);

        $this->actingAs($this->adminWith(['settings']))->putJson('/api/v1/admin/site-settings', ['chat' => ['attachment_max_kb' => 50]])
            ->assertStatus(422)->assertJsonValidationErrors(['chat.attachment_max_kb']);
        $this->actingAs($this->adminWith(['settings']))->putJson('/api/v1/admin/site-settings', ['chat' => ['attachment_max_kb' => 200]])
            ->assertOk()->assertJsonPath('data.chat.attachment_max_kb', 200);
        $this->assertSame(200, (int) Setting::where('key', 'chat.attachment_max_kb')->value('value'));
        $this->getJson('/api/v1/upload-limits')->assertOk()->assertJsonPath('data.chatKb', 200);

        $this->app['auth']->forgetGuards();
        $this->actingAs($customer)->post('/api/v1/customer/chat/messages', ['file' => UploadedFile::fake()->create('besar.pdf', 300, 'application/pdf')], ['Accept' => 'application/json'])
            ->assertStatus(413)->assertJsonPath('code', 'FILE_TOO_LARGE');
        $this->actingAs($customer)->post('/api/v1/customer/chat/messages', ['file' => UploadedFile::fake()->create('kecil.pdf', 150, 'application/pdf')], ['Accept' => 'application/json'])
            ->assertStatus(201);
        $this->actingAs($customer)->getJson('/api/v1/customer/chat')->assertOk()->assertJsonPath('data.attachmentMaxKb', 200);
    }

    public function test_guest_sends_and_opens_attachments_with_the_conversation_token(): void
    {
        $admin = $this->adminWith(['chat']);
        $token = $this->postJson('/api/v1/chat/guest', ['name' => 'Rina', 'email' => 'rina@example.com', 'body' => 'Halo'])->assertStatus(201)->json('data.token');

        $this->post('/api/v1/chat/guest/messages', ['token' => $token], ['Accept' => 'application/json'])
            ->assertStatus(422)->assertJsonValidationErrors(['body']);
        $message = $this->post('/api/v1/chat/guest/messages', ['token' => $token, 'file' => UploadedFile::fake()->image('foto.png')], ['Accept' => 'application/json'])
            ->assertStatus(201)->assertJsonPath('data.message.attachment.kind', 'image')->json('data.message');
        $mediaId = $message['attachment']['mediaId'];
        $this->assertStringContainsString('/api/v1/chat/guest/files/'.$mediaId.'?token='.$token, $message['attachment']['url']);
        $this->getJson('/api/v1/chat/guest?token='.$token)->assertOk()
            ->assertJsonPath('data.messages.1.attachment.url', $message['attachment']['url']);

        // Berkas lewat token: token benar OK, salah 404, tanpa token 422; rute sesi /files menolak tamu (401).
        $this->get('/api/v1/chat/guest/files/'.$mediaId.'?token='.$token)->assertOk();
        $this->getJson('/api/v1/chat/guest/files/'.$mediaId.'?token=salah')->assertStatus(404);
        $this->getJson('/api/v1/chat/guest/files/'.$mediaId)->assertStatus(422);
        $this->getJson('/api/v1/files/'.$mediaId)->assertStatus(401);

        // Tamu lain tidak bisa membuka berkas percakapan ini dengan tokennya sendiri.
        $other = $this->postJson('/api/v1/chat/guest', ['name' => 'Andi', 'email' => 'andi@example.com', 'body' => 'Halo'])->json('data.token');
        $this->getJson('/api/v1/chat/guest/files/'.$mediaId.'?token='.$other)->assertStatus(404);

        // Lampiran admin ke tamu terbuka lewat token; setelah admin menariknya, tamu tidak bisa membukanya lagi.
        $conversation = ChatConversation::where('guest_token', $token)->first();
        $adminFile = $this->actingAs($admin)->post('/api/v1/admin/chats/'.$conversation->id.'/messages', ['body' => 'Brosur', 'file' => UploadedFile::fake()->create('brosur.pdf', 100, 'application/pdf')], ['Accept' => 'application/json'])
            ->assertStatus(201)->json('data.message');
        $this->app['auth']->forgetGuards();
        $this->get('/api/v1/chat/guest/files/'.$adminFile['attachment']['mediaId'].'?token='.$token)->assertOk();
        $this->actingAs($admin)->postJson('/api/v1/admin/chats/'.$conversation->id.'/messages/'.$adminFile['id'].'/retract')->assertOk();
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/chat/guest/files/'.$adminFile['attachment']['mediaId'].'?token='.$token)->assertStatus(404);
        $this->assertNotNull(ChatMessage::find($adminFile['id'])->attachment_media_id);
    }
}
