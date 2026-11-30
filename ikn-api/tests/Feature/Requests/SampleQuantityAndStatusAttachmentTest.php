<?php

namespace Tests\Feature\Requests;

use App\Mail\Requests\RequestStatusChanged;
use App\Models\AuditLog;
use App\Models\Media;
use App\Models\QuoteRequest;
use App\Models\SampleRequest;
use App\Models\SampleRequestItem;
use App\Services\Media\MediaService;
use App\Services\Requests\RequestStatusAttachments;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\Support\CatalogFixtures;
use Tests\Support\SeedsRegions;
use Tests\TestCase;

// Jumlah sampel ditentukan IKN saat menyetujui + lampiran pada perubahan status (ASUMSI A-112).
class SampleQuantityAndStatusAttachmentTest extends TestCase
{
    use CatalogFixtures, RefreshDatabase, SeedsRegions;

    private ?\App\Models\Product $gloves = null;

    private ?\App\Models\Product $resiprene = null;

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
        Storage::fake('private');
    }

    private function renderMail($mailable): string
    {
        $this->app->instance('mailer', (new \Illuminate\Mail\MailManager($this->app))->mailer());

        return $mailable->render();
    }

    private function payload(array $overrides = []): array
    {
        $this->gloves ??= $this->makeProduct(['slug' => 'sarung-egrek', 'unit' => 'pcs']);
        $this->resiprene ??= $this->makeProduct(['slug' => 'resiprene-35', 'unit' => 'kg']);

        return array_replace([
            'companyName' => 'PT Uji Sampel',
            'businessType' => 'manufacturer',
            'companyAddress' => ['countryCode' => 'MY', 'province' => 'Selangor', 'city' => 'Shah Alam', 'addressLine' => 'Lot 12', 'postalCode' => '40200', 'lat' => 3.07, 'lng' => 101.52],
            'picName' => 'Ahmad',
            'picPhone' => '+60123456789',
            'picEmail' => 'ahmad@uji.example',
            // Klien lama masih mengirim quantity: diterima tetapi diabaikan.
            'items' => [['productId' => $this->gloves->id, 'quantity' => 50], ['productId' => $this->resiprene->id, 'specNote' => 'Untuk uji lab']],
            'shippingSameAsCompany' => true,
        ], $overrides);
    }

    private function submit(?\App\Models\User $as = null): SampleRequest
    {
        ($as ? $this->actingAs($as) : $this)->postJson('/api/v1/sample-requests', $this->payload())->assertCreated();
        $this->app['auth']->forgetGuards();

        return SampleRequest::latest('id')->firstOrFail();
    }

    private function approveBody(SampleRequest $sample, array $override = []): array
    {
        $items = $sample->items()->get();

        return array_merge([
            'status' => 'approved',
            'shippingPayer' => 'ikn',
            'items' => [
                ['id' => $items[0]->id, 'approvedQuantity' => 3],
                ['id' => $items[1]->id, 'approvedQuantity' => 1.5, 'approvedUnit' => 'kantong'],
            ],
        ], $override);
    }

    public function test_requester_cannot_set_quantity(): void
    {
        $sample = $this->submit();

        $this->assertSame([null, null], $sample->items()->pluck('quantity')->all());
        $this->assertSame([null, null], $sample->items()->pluck('approved_quantity')->all());
        $this->postJson('/api/v1/requests/track', ['number' => $sample->number, 'email' => 'ahmad@uji.example'])->assertOk()
            ->assertJsonPath('data.items.0.quantity', null)
            ->assertJsonPath('data.items.0.approvedQuantity', null)
            ->assertJsonPath('data.items.1.specNote', 'Untuk uji lab');

        // RFQ tetap wajib jumlah dari pemohon.
        $rfq = $this->payload(['items' => [['productId' => $this->gloves->id]]]);
        unset($rfq['shippingSameAsCompany']);
        $this->postJson('/api/v1/quote-requests', $rfq)->assertStatus(422)->assertJsonValidationErrors(['items.0.quantity']);
    }

    public function test_approve_requires_quantity_for_every_item_and_stores_it(): void
    {
        $customer = $this->customer(['email' => 'ahmad@uji.example']);
        $sample = $this->submit($customer);
        $admin = $this->adminWith(['orders']);
        $url = '/api/v1/admin/sample-requests/'.$sample->number.'/status';
        $items = $sample->items()->get();

        $this->actingAs($admin)->putJson($url, ['status' => 'approved', 'shippingPayer' => 'ikn'])
            ->assertStatus(422)->assertJsonValidationErrors(['items']);
        $this->actingAs($admin)->putJson($url, $this->approveBody($sample, ['items' => [['id' => $items[0]->id, 'approvedQuantity' => 3]]]))
            ->assertStatus(422)->assertJsonValidationErrors(['items']);
        $this->actingAs($admin)->putJson($url, $this->approveBody($sample, ['items' => [['id' => $items[0]->id, 'approvedQuantity' => 0], ['id' => $items[1]->id, 'approvedQuantity' => 1]]]))
            ->assertStatus(422)->assertJsonValidationErrors(['items.0.approvedQuantity']);
        // below 0.01 or more than 2 decimals would round to a different stored value (decimal 15,2)
        foreach ([0.004, 1.234] as $bad) {
            $this->actingAs($admin)->putJson($url, $this->approveBody($sample, ['items' => [['id' => $items[0]->id, 'approvedQuantity' => $bad], ['id' => $items[1]->id, 'approvedQuantity' => 1]]]))
                ->assertStatus(422)->assertJsonValidationErrors(['items.0.approvedQuantity']);
        }
        $other =SampleRequestItem::create(['sample_request_id' => $this->submit()->id, 'product_name' => ['id' => 'X'], 'unit' => 'pcs']);
        $this->actingAs($admin)->putJson($url, $this->approveBody($sample, ['items' => [['id' => $items[0]->id, 'approvedQuantity' => 3], ['id' => $other->id, 'approvedQuantity' => 1]]]))
            ->assertStatus(422)->assertJsonValidationErrors(['items.1.id']);
        $this->assertSame('new', $sample->fresh()->status);

        $this->actingAs($admin)->putJson($url, $this->approveBody($sample))->assertOk()
            ->assertJsonPath('data.status', 'approved')
            ->assertJsonPath('data.items.0.approvedQuantity', 3)
            ->assertJsonPath('data.items.0.approvedUnit', 'pcs')
            ->assertJsonPath('data.items.1.approvedQuantity', 1.5)
            ->assertJsonPath('data.items.1.approvedUnit', 'kantong')
            ->assertJsonPath('data.history.1.meta.approvedItems.0.quantity', 3)
            ->assertJsonPath('data.history.1.meta.approvedItems.1.unit', 'kantong');

        $this->assertEquals([3.0, 1.5], $sample->items()->get()->map->approvedQuantity()->all());

        // Pemohon melihatnya di portal, halaman lacak, dan daftar.
        $this->actingAs($customer)->getJson('/api/v1/customer/requests/'.$sample->number)->assertOk()
            ->assertJsonPath('data.items.1.approvedQuantity', 1.5);
        $this->actingAs($customer)->getJson('/api/v1/customer/requests?kind=sample')->assertOk()
            ->assertJsonPath('data.0.items.0.approvedQuantity', 3);
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/requests/track/'.$sample->fresh()->tracking_token)->assertOk()
            ->assertJsonPath('data.items.0.approvedQuantity', 3)
            ->assertJsonPath('data.items.0.approvedUnit', 'pcs');
    }

    public function test_status_email_shows_approved_quantity_and_attachment_names_only(): void
    {
        $sample = $this->submit();
        $admin = $this->adminWith(['orders']);
        $url = '/api/v1/admin/sample-requests/'.$sample->number.'/status';
        $this->actingAs($admin)->putJson($url, $this->approveBody($sample))->assertOk();

        $sample = $sample->fresh();
        $sample->locale = 'id';
        $approvedHistory = $sample->histories()->where('to_status', 'approved')->firstOrFail();
        $html = $this->renderMail(new RequestStatusChanged($sample, $approvedHistory));
        $this->assertStringContainsString('Jumlah sampel yang disetujui', $html);
        $this->assertStringContainsString('1,5 kantong', $html);

        $this->actingAs($admin)->post($url, [
            'payload' => json_encode(['status' => 'shipped', 'courier' => 'JNE', 'trackingNumber' => 'JNE123']),
            'attachments' => [UploadedFile::fake()->create('Delivery Order SMP.pdf', 120, 'application/pdf')],
        ], ['Accept' => 'application/json'])->assertOk();

        $shipped = $sample->histories()->where('to_status', 'shipped')->firstOrFail();
        Mail::assertQueued(RequestStatusChanged::class, fn ($mail) => $mail->history->is($shipped));
        $sample->locale = 'en';
        $html = $this->renderMail(new RequestStatusChanged($sample, $shipped));
        $this->assertStringContainsString('Delivery Order SMP.pdf', $html);
        $this->assertStringContainsString('Attachments', $html);
        $this->assertStringContainsString($sample->tracking_token, $html);
        $this->assertStringNotContainsString('/api/v1/files/', $html);
        $this->assertStringNotContainsString('/files/'.$shipped->attachments()->first()->id, $html);
    }

    public function test_attachment_upload_on_transition_for_sample_and_rfq(): void
    {
        $sample = $this->submit();
        $admin = $this->adminWith(['orders']);
        $url = '/api/v1/admin/sample-requests/'.$sample->number.'/status';

        $response = $this->actingAs($admin)->post($url, [
            'payload' => json_encode($this->approveBody($sample)),
            'attachments' => [
                UploadedFile::fake()->create('packing-list.pdf', 50, 'application/pdf'),
                UploadedFile::fake()->image('foto-sampel.png', 20, 20),
            ],
        ], ['Accept' => 'application/json'])->assertOk();

        $files = $response->json('data.history.1.attachments');
        $this->assertCount(2, $files);
        $this->assertSame('packing-list.pdf', $files[0]['originalName']);
        $this->assertStringEndsWith('/api/v1/files/'.$files[0]['id'], $files[0]['url']);
        $media = Media::findOrFail($files[0]['id']);
        $this->assertSame(Media::DISK_PRIVATE, $media->disk);
        Storage::disk('private')->assertExists($media->path);
        $this->assertSame(2, DB::table(RequestStatusAttachments::TABLE)->count());

        // Lampiran opsional: transisi tanpa berkas tetap jalan (JSON PUT).
        $this->actingAs($admin)->putJson($url, ['status' => 'shipped', 'courier' => 'DHL', 'trackingNumber' => 'D1'])->assertOk()
            ->assertJsonPath('data.history.2.attachments', []);

        // Audit log tetap tercatat untuk request multipart (nama berkas, bukan objek berkas).
        $log = AuditLog::where('action', 'like', 'POST %sample-requests/{sampleRequest}/status')->firstOrFail();
        $this->assertSame('packing-list.pdf', $log->after['attachments'][0]['name']);

        // RFQ memakai kartu yang sama.
        $rfqPayload = $this->payload(['items' => [['productId' => $this->gloves->id, 'quantity' => 10]]]);
        $this->postJson('/api/v1/quote-requests', $rfqPayload)->assertCreated();
        $rfq = QuoteRequest::firstOrFail();
        $this->actingAs($admin)->post('/api/v1/admin/quote-requests/'.$rfq->number.'/status', [
            'payload' => json_encode(['status' => 'in_progress', 'note' => 'Lihat lampiran']),
            'attachments' => [UploadedFile::fake()->create('spesifikasi.pdf', 30, 'application/pdf')],
        ], ['Accept' => 'application/json'])->assertOk()
            ->assertJsonPath('data.status', 'in_progress')
            ->assertJsonPath('data.history.1.attachments.0.originalName', 'spesifikasi.pdf');
    }

    public function test_attachment_validation_and_cleanup_on_conflict(): void
    {
        $sample = $this->submit();
        $admin = $this->adminWith(['orders']);
        $url = '/api/v1/admin/sample-requests/'.$sample->number.'/status';
        $post = fn (array $files, array $body = ['status' => 'rejected', 'note' => 'Tidak tersedia']) => $this->actingAs($admin)
            ->post($url, ['payload' => json_encode($body), 'attachments' => $files], ['Accept' => 'application/json']);

        $post([UploadedFile::fake()->create('catatan.txt', 5, 'text/plain')])->assertStatus(422)
            ->assertJsonValidationErrors(['attachments.0'])
            ->assertJsonPath('errors', ['attachments.0' => [__('requests.status_attachment_type')]]);
        $post([UploadedFile::fake()->create('besar.pdf', 10241, 'application/pdf')])->assertStatus(422)
            ->assertJsonPath('errors', ['attachments.0' => [__('requests.status_attachment_size', ['max' => '10 MB'])]]);
        $four = array_map(fn ($i) => UploadedFile::fake()->create("do-$i.pdf", 5, 'application/pdf'), range(1, 4));
        $post($four)->assertStatus(422)->assertJsonPath('errors', ['attachments' => [__('requests.status_attachment_count', ['max' => 3])]]);
        $this->assertSame(0, Media::count());

        // Transisi ditolak 409 setelah unggah: berkas tidak tertinggal.
        $post([UploadedFile::fake()->create('do.pdf', 5, 'application/pdf')], ['status' => 'delivered'])->assertStatus(409)
            ->assertJsonPath('code', 'INVALID_TRANSITION');
        $this->assertSame(0, Media::count());
        $this->assertSame([], Storage::disk('private')->allFiles());
    }

    public function test_access_matrix_for_status_attachments(): void
    {
        $owner = $this->customer(['email' => 'ahmad@uji.example']);
        $sample = $this->submit($owner);
        $otherSample = $this->submit();
        $admin = $this->adminWith(['orders']);
        $this->actingAs($admin)->post('/api/v1/admin/sample-requests/'.$sample->number.'/status', [
            'payload' => json_encode($this->approveBody($sample)),
            'attachments' => [UploadedFile::fake()->create("Delivery \"Order\"\n.pdf", 20, 'application/pdf')],
        ], ['Accept' => 'application/json'])->assertOk();
        $mediaId = (int) DB::table(RequestStatusAttachments::TABLE)->value('media_id');
        $file = '/api/v1/files/'.$mediaId;

        $ok = $this->actingAs($admin)->fromFrontend()->get($file)->assertOk();
        $this->assertSame('nosniff', $ok->headers->get('X-Content-Type-Options'));
        $this->assertStringNotContainsString("\n", (string) $ok->headers->get('Content-Disposition'));
        $this->assertStringStartsWith('inline;', (string) $ok->headers->get('Content-Disposition'));

        $this->actingAs($this->adminWith(['content']))->fromFrontend()->get($file)->assertNotFound();
        $this->actingAs($owner)->fromFrontend()->get($file)->assertOk();
        $this->actingAs($this->customer(['email' => 'lain@uji.example']))->fromFrontend()->get($file)->assertNotFound();
        $this->app['auth']->forgetGuards();
        $this->getJson($file)->assertStatus(401);

        // Tamu: hanya lewat token permintaan pemilik lampiran.
        $token = $sample->fresh()->tracking_token;
        $guest = $this->get('/api/v1/requests/track/'.$token.'/files/'.$mediaId)->assertOk();
        $this->assertSame('nosniff', $guest->headers->get('X-Content-Type-Options'));
        $this->get('/api/v1/requests/track/'.$otherSample->fresh()->tracking_token.'/files/'.$mediaId)->assertNotFound();
        $this->get('/api/v1/requests/track/'.str_repeat('x', 48).'/files/'.$mediaId)->assertNotFound();

        // Detail pemohon lewat token memakai URL bertoken; detail portal memakai /files.
        $this->getJson('/api/v1/requests/track/'.$token)->assertOk()
            ->assertJsonPath('data.history.1.attachments.0.url', url('/api/v1/requests/track/'.$token.'/files/'.$mediaId));
        $this->actingAs($owner)->getJson('/api/v1/customer/requests/'.$sample->number)->assertOk()
            ->assertJsonPath('data.history.1.attachments.0.url', url($file));
    }

    public function test_referenced_attachment_cannot_be_deleted(): void
    {
        $sample = $this->submit();
        $admin = $this->adminWith(['orders']);
        $this->actingAs($admin)->post('/api/v1/admin/sample-requests/'.$sample->number.'/status', [
            'payload' => json_encode(['status' => 'rejected', 'note' => 'Stok habis']),
            'attachments' => [UploadedFile::fake()->create('surat.pdf', 10, 'application/pdf')],
        ], ['Accept' => 'application/json'])->assertOk();
        $media = Media::firstOrFail();

        $this->assertTrue(app(MediaService::class)->isReferenced($media));
        $this->actingAs($this->adminWith(['media']))->deleteJson('/api/v1/admin/media/'.$media->id)
            ->assertStatus(409)->assertJsonPath('code', 'MEDIA_IN_USE');
        $this->assertTrue(Media::whereKey($media->id)->exists());
    }

    public function test_migrations_roll_back_and_reapply(): void
    {
        $sample = $this->submit();
        $item = $sample->items()->firstOrFail();
        $item->forceFill(['approved_quantity' => 4])->save();

        require_once database_path('migrations/2026_12_01_000110_add_approved_quantity_to_sample_request_items_table.php');
        require_once database_path('migrations/2026_12_01_000120_create_request_status_history_attachments_table.php');
        $quantity = new \AddApprovedQuantityToSampleRequestItemsTable();
        $files = new \CreateRequestStatusHistoryAttachmentsTable();

        $files->down();
        $quantity->down();
        $this->assertFalse(Schema::hasTable(RequestStatusAttachments::TABLE));
        $this->assertFalse(Schema::hasColumn('sample_request_items', 'approved_quantity'));
        // Kolom lama wajib terisi lagi: dari jumlah disetujui, selain itu 0.
        $this->assertEquals([4.0, 0.0], array_map('floatval', DB::table('sample_request_items')->where('sample_request_id', $sample->id)->orderBy('id')->pluck('quantity')->all()));

        $quantity->up();
        $files->up();
        $this->assertTrue(Schema::hasColumns('sample_request_items', ['approved_quantity', 'approved_unit']));
        $this->assertTrue(Schema::hasTable(RequestStatusAttachments::TABLE));
        DB::table('sample_request_items')->where('id', $item->id)->update(['quantity' => null]);
        $this->assertNull(DB::table('sample_request_items')->where('id', $item->id)->value('quantity'));
    }
}
