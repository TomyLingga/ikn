<?php

namespace Tests\Feature\Commerce;

use App\Mail\Commerce\SignedInvoiceUploaded;
use App\Models\Media;
use App\Models\OrderAttachment;
use App\Models\UserNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\Support\CommerceFixtures;
use Tests\TestCase;

// ASUMSI A-103: scan invoice bertanda tangan = lampiran order kind signed_invoice, satu per order, diunduh customer.
class SignedInvoiceTest extends TestCase
{
    use RefreshDatabase, CommerceFixtures;

    public function test_admin_uploads_and_replaces_signed_invoice_and_owner_downloads_it(): void
    {
        Mail::fake();
        $this->setUpCommerce();
        $pending = $this->placeOrder($this->makeProduct([], 10), 1);
        $paid = $this->payOrder($this->placeOrder($this->makeProduct([], 10), 1));
        $admin = $this->adminWith(['orders']);
        $url = fn ($o) => '/api/v1/admin/orders/'.$o->number.'/attachments';
        $pdf = fn (string $name = 'invoice-ttd.pdf') => UploadedFile::fake()->create($name, 80, 'application/pdf');

        // Belum dibayar (belum ada invoice) → 409; jenis tidak dikenal → 422; berkas Office → 415.
        $this->actingAs($admin)->post($url($pending), ['file' => $pdf(), 'kind' => 'signed_invoice'])->assertStatus(409);
        $this->actingAs($admin)->postJson($url($paid), ['file' => $pdf(), 'kind' => 'kontrak'])->assertStatus(422)->assertJsonValidationErrors(['kind']);
        $this->actingAs($admin)->post($url($paid), ['file' => UploadedFile::fake()->create('a.docx', 10, 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'), 'kind' => 'signed_invoice'])->assertStatus(415);

        // Lampiran biasa tidak dianggap invoice bertanda tangan.
        $this->actingAs($admin)->post($url($paid), ['file' => $pdf('surat-jalan.pdf')])->assertStatus(201)
            ->assertJsonCount(1, 'data.attachments')->assertJsonPath('data.signedInvoice', null);

        $this->actingAs($admin)->post($url($paid), ['file' => $pdf(), 'kind' => 'signed_invoice'])
            ->assertStatus(201)
            ->assertJsonCount(1, 'data.attachments')
            ->assertJsonPath('data.signedInvoice.kind', 'signed_invoice')
            ->assertJsonPath('data.signedInvoice.file.originalName', 'invoice-ttd.pdf');
        $firstMedia = OrderAttachment::where('kind', 'signed_invoice')->first()->media;
        Mail::assertQueued(SignedInvoiceUploaded::class, fn ($mail) => $mail->order->is($paid) && $mail->replaced === false && $mail->hasTo($this->buyer->email));
        $this->assertSame(1, UserNotification::where('user_id', $this->buyer->id)->where('type', 'order.signed_invoice')->count());
        $this->assertSame(0, UserNotification::where('user_id', $this->buyer->id)->where('type', 'order.attachment')->where('body->id', 'like', '%invoice-ttd%')->count());

        // Unggah ulang (gambar) menggantikan yang lama: baris + berkas lama dihapus, tetap satu.
        $this->actingAs($admin)->post($url($paid), ['file' => UploadedFile::fake()->image('invoice-ttd.jpg'), 'kind' => 'signed_invoice'])
            ->assertStatus(201)->assertJsonPath('data.signedInvoice.file.mime', 'image/jpeg');
        $this->assertSame(1, OrderAttachment::where('order_id', $paid->id)->where('kind', 'signed_invoice')->count());
        $this->assertDatabaseMissing('media', ['id' => $firstMedia->id]);
        Storage::disk('private')->assertMissing($firstMedia->path);
        Mail::assertQueued(SignedInvoiceUploaded::class, fn ($mail) => $mail->replaced === true);
        $this->assertSame(2, UserNotification::where('user_id', $this->buyer->id)->where('type', 'order.signed_invoice')->count());

        $current = OrderAttachment::where('kind', 'signed_invoice')->first();

        // Customer pemilik melihat dan mengunduh; customer lain 403; admin tanpa modul orders tidak bisa mengunggah.
        $this->app['auth']->forgetGuards();
        $this->actingAs($this->buyer)->getJson('/api/v1/customer/orders/'.$paid->number)
            ->assertOk()->assertJsonPath('data.signedInvoice.id', $current->id)->assertJsonCount(1, 'data.attachments');
        $this->actingAs($this->buyer)->fromFrontend()->get('/api/v1/files/'.$current->media_id)->assertOk();
        $this->app['auth']->forgetGuards();
        $this->actingAs($this->customer(['email' => 'lain@example.com']))->fromFrontend()->get('/api/v1/files/'.$current->media_id)->assertStatus(403);
        $this->app['auth']->forgetGuards();
        $this->actingAs($this->adminWith(['payments']))->post($url($paid), ['file' => $pdf(), 'kind' => 'signed_invoice'])->assertStatus(403);

        // Hapus lewat rute lampiran yang sama.
        $this->app['auth']->forgetGuards();
        $this->actingAs($admin)->deleteJson($url($paid).'/'.$current->id)->assertOk()->assertJsonPath('data.signedInvoice', null);
        $this->assertSame(0, Media::where('collection', 'order-attachments')->whereKey($current->media_id)->count());
    }
}
