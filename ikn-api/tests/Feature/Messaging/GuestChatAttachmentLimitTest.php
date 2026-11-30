<?php

namespace Tests\Feature\Messaging;

use App\Models\ChatMessage;
use App\Models\Media;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Review 2026-11-30: tamu tanpa akun tidak boleh membanjiri disk lewat lampiran chat (hosting produksi ~1,2 GB kosong).
 * Batas per menit per IP/percakapan, kuota 24 jam per percakapan (jumlah dan ukuran), dan berkas per IP per 24 jam.
 */
class GuestChatAttachmentLimitTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('private');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function guest(string $email = 'rina@example.com', string $ip = '203.0.113.7'): string
    {
        return $this->withServerVariables(['REMOTE_ADDR' => $ip])
            ->postJson('/api/v1/chat/guest', ['name' => 'Rina', 'email' => $email, 'body' => 'Halo'])->assertStatus(201)->json('data.token');
    }

    private function sendFile(string $token, string $ip = '203.0.113.7', int $kb = 10)
    {
        return $this->withServerVariables(['REMOTE_ADDR' => $ip])
            ->post('/api/v1/chat/guest/messages', ['token' => $token, 'file' => UploadedFile::fake()->create('a.pdf', $kb, 'application/pdf')], ['Accept' => 'application/json']);
    }

    public function test_files_per_minute_are_limited_but_text_messages_are_not(): void
    {
        config(['ikn.chat.guest_attachments_per_minute' => 2]);
        $token = $this->guest();

        $this->sendFile($token)->assertStatus(201);
        $this->sendFile($token)->assertStatus(201);
        $this->sendFile($token)->assertStatus(429)->assertJsonPath('code', 'CHAT_ATTACHMENT_RATE_LIMITED')
            ->assertJsonStructure(['message', 'meta' => ['retryAfter']]);
        // Pesan teks tetap jalan; berkas ditolak sebelum disimpan.
        $this->postJson('/api/v1/chat/guest/messages', ['token' => $token, 'body' => 'Masih bisa teks'])->assertStatus(201);
        $this->assertSame(2, Media::count());

        // Percakapan lain dari IP yang sama juga kena batas IP.
        $other = $this->guest('andi@example.com');
        $this->sendFile($other)->assertStatus(429)->assertJsonPath('code', 'CHAT_ATTACHMENT_RATE_LIMITED');
        // Setelah semenit, boleh lagi.
        Carbon::setTestNow(now()->addSeconds(61));
        $this->sendFile($token)->assertStatus(201);
    }

    public function test_daily_quota_per_conversation_counts_files_and_size(): void
    {
        config(['ikn.chat.guest_attachments_per_minute' => 100, 'ikn.chat.guest_daily_attachment_count' => 3, 'ikn.chat.guest_daily_attachment_kb' => 100]);
        $token = $this->guest();

        $this->sendFile($token, '203.0.113.7', 40)->assertStatus(201);
        $this->sendFile($token, '198.51.100.9', 40)->assertStatus(201);
        // 40 + 40 + 40 KB > 100 KB.
        $response = $this->sendFile($token, '192.0.2.1', 40)->assertStatus(429)->assertJsonPath('code', 'CHAT_ATTACHMENT_QUOTA');
        $this->assertStringContainsString('24', $response->json('message'));
        $this->sendFile($token, '192.0.2.1', 5)->assertStatus(201);
        // Jumlah berkas: 3 sudah terpakai.
        $this->sendFile($token, '192.0.2.2', 1)->assertStatus(429)->assertJsonPath('code', 'CHAT_ATTACHMENT_QUOTA')->assertJsonPath('meta.usedFiles', 3);
        $this->assertSame(3, ChatMessage::whereNotNull('attachment_media_id')->count());

        // Lewat 24 jam kuota pulih.
        Carbon::setTestNow(now()->addHours(25));
        $this->sendFile($token, '192.0.2.2', 1)->assertStatus(201);
    }

    public function test_files_per_ip_per_day_cover_new_conversations(): void
    {
        config(['ikn.chat.guest_attachments_per_minute' => 100, 'ikn.chat.guest_daily_attachments_per_ip' => 2]);

        $this->sendFile($this->guest('a@example.com'))->assertStatus(201);
        $this->sendFile($this->guest('b@example.com'))->assertStatus(201);
        $this->sendFile($this->guest('c@example.com'))->assertStatus(429)->assertJsonPath('code', 'CHAT_ATTACHMENT_QUOTA')->assertJsonPath('meta.scope', 'ip');
        $this->sendFile($this->guest('d@example.com', '198.51.100.20'), '198.51.100.20')->assertStatus(201);
    }

    public function test_guest_file_response_is_nosniff_with_a_safe_filename(): void
    {
        $token = $this->guest();
        $message = $this->post('/api/v1/chat/guest/messages', [
            'token' => $token,
            'file' => UploadedFile::fake()->create("lap\"oran; x=1 é.pdf", 10, 'application/pdf'),
        ], ['Accept' => 'application/json'])->assertStatus(201)->json('data.message');

        $response = $this->get('/api/v1/chat/guest/files/'.$message['attachment']['mediaId'].'?token='.$token)->assertOk();
        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        $disposition = $response->headers->get('Content-Disposition');
        $this->assertStringStartsWith('inline; filename="lap_oran; x=1 _.pdf"', $disposition);
        $this->assertStringContainsString("filename*=utf-8''", $disposition);
    }
}
