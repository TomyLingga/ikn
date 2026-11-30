<?php

namespace Tests\Feature\Requests;

use App\Models\Media;
use App\Models\QuoteRequest;
use App\Services\Requests\RequestNumberGenerator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Support\CatalogFixtures;
use Tests\Support\SeedsRegions;
use Tests\TestCase;

/**
 * Review 2026-11-30: lampiran RFQ tidak yatim saat 422, nomor setelah -9999 tidak bentrok, berkas lampiran lewat token
 * dikirim dengan nosniff dan nama berkas aman.
 */
class QuoteRequestIntakeReviewTest extends TestCase
{
    use CatalogFixtures, RefreshDatabase, SeedsRegions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRegions();
        Mail::fake();
        Storage::fake('private');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private ?\App\Models\Product $product = null;

    private function payload(array $overrides = []): array
    {
        $product = $this->product ??= $this->makeProduct(['slug' => 'resiprene-35', 'price_mode' => 'quote', 'price' => null, 'unit' => 'kg']);

        return array_replace_recursive([
            'companyName' => 'PT Cat Nusantara',
            'businessType' => 'manufacturer',
            'companyAddress' => ['countryCode' => 'ID', 'provinceCode' => '12', 'regencyCode' => '12.71', 'addressLine' => 'Jl. Industri No. 5'],
            'picName' => 'Rizky',
            'picPhone' => '081288899900',
            'picEmail' => 'rizky@catnusantara.co.id',
            'items' => [['productId' => $product->id, 'quantity' => 5000]],
        ], $overrides);
    }

    private function submit(array $payload, string $name = 'gambar.pdf')
    {
        return $this->post('/api/v1/quote-requests', [
            'payload' => json_encode($payload),
            'attachment' => UploadedFile::fake()->create($name, 200, 'application/pdf'),
        ], ['Accept' => 'application/json']);
    }

    public function test_attachment_is_not_stored_when_items_or_region_fail_validation(): void
    {
        // Kabupaten bukan anak provinsi (dicek RequesterData, setelah Form Request).
        $this->submit($this->payload(['companyAddress' => ['regencyCode' => '31.75']]))
            ->assertStatus(422)->assertJsonValidationErrors(['companyAddress.regencyCode']);
        // Produk tidak dikenal.
        $this->submit($this->payload(['items' => [['productId' => 999999, 'quantity' => 1]]]))->assertStatus(422);

        $this->assertSame(0, QuoteRequest::count());
        $this->assertSame(0, Media::count());
        $this->assertSame([], Storage::disk('private')->allFiles());

        // Data benar: berkas tersimpan dan dirujuk RFQ.
        $this->submit($this->payload())->assertCreated();
        $rfq = QuoteRequest::firstOrFail();
        $this->assertNotNull($rfq->attachment_media_id);
        $this->assertCount(1, Storage::disk('private')->allFiles());
    }

    public function test_attachment_is_removed_when_creation_fails_after_upload(): void
    {
        // Galat DB setelah unggah (nomor bentrok): berkas yang tidak dirujuk RFQ mana pun dihapus.
        $this->mock(RequestNumberGenerator::class, fn ($mock) => $mock->shouldReceive('next')->andReturn('RFQ-202611-0001'));
        $this->submit($this->payload())->assertCreated();
        $this->assertSame(1, Media::count());

        try {
            $this->withoutExceptionHandling()->submit($this->payload());
            $this->fail('Expected a duplicate number error');
        } catch (\Illuminate\Database\QueryException $e) {
            $this->assertSame('23505', $e->getCode());
        }
        $this->assertSame(1, QuoteRequest::count());
        $this->assertSame(1, Media::count());
        $this->assertCount(1, Storage::disk('private')->allFiles());
    }

    public function test_number_after_9999_does_not_collide(): void
    {
        Carbon::setTestNow('2026-11-30 10:00:00');
        $seed = fn (string $number) => DB::table('quote_requests')->insert([
            'number' => $number, 'status' => 'closed', 'locale' => 'id', 'company_name' => 'PT A', 'business_type' => 'manufacturer',
            'company_address' => json_encode(['countryCode' => 'ID']), 'pic_name' => 'A', 'pic_phone' => '0811', 'pic_email' => 'a@a.co.id',
            'tracking_token' => Str::random(48), 'created_at' => now(), 'updated_at' => now(),
        ]);
        $seed('RFQ-202611-9998');
        $seed('RFQ-202611-9999');

        $generator = app(RequestNumberGenerator::class);
        $this->assertSame('RFQ-202611-10000', DB::transaction(fn () => $generator->next('RFQ', 'quote_requests')));
        $seed('RFQ-202611-10000');
        $this->assertSame('RFQ-202611-10001', DB::transaction(fn () => $generator->next('RFQ', 'quote_requests')));

        // Lewat API juga: nomor lima digit tetap bisa dilacak.
        $this->postJson('/api/v1/quote-requests', $this->payload())->assertCreated()->assertJsonPath('data.number', 'RFQ-202611-10001');
    }

    public function test_token_attachment_is_nosniff_with_a_safe_filename(): void
    {
        $this->submit($this->payload(), "teknik\"; evil=1 ü.pdf")->assertCreated();
        $rfq = QuoteRequest::firstOrFail();

        $response = $this->get('/api/v1/requests/track/'.$rfq->tracking_token.'/attachment')->assertOk();
        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        $disposition = $response->headers->get('Content-Disposition');
        $this->assertStringStartsWith('inline; filename="teknik_; evil=1 _.pdf"', $disposition);
        $this->assertStringContainsString("filename*=utf-8''teknik%22%3B%20evil%3D1%20%C3%BC.pdf", $disposition);
    }
}
