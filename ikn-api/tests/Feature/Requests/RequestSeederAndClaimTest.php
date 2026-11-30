<?php

namespace Tests\Feature\Requests;

use App\Models\QuoteRequest;
use App\Models\SampleRequest;
use App\Services\Account\RegistrationService;
use Database\Seeders\CatalogSeeder;
use Database\Seeders\CustomerSeeder;
use Database\Seeders\RequestDemoSeeder;
use Database\Seeders\UserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class RequestSeederAndClaimTest extends TestCase
{
    use RefreshDatabase;

    public function test_demo_seeder_covers_statuses_and_is_idempotent(): void
    {
        Storage::fake('public');
        Storage::fake('private');
        foreach ([UserSeeder::class, CustomerSeeder::class, CatalogSeeder::class, RequestDemoSeeder::class, RequestDemoSeeder::class] as $seeder) {
            $this->seed($seeder);
        }

        $this->assertEqualsCanonicalizing(['new', 'in_progress', 'closed', 'cancelled'], QuoteRequest::pluck('status')->all());
        $this->assertEqualsCanonicalizing(['new', 'approved', 'shipped', 'delivered', 'rejected'], SampleRequest::pluck('status')->all());
        $this->assertSame(4, QuoteRequest::count());
        $this->assertSame(['ikn', 'customer'], SampleRequest::whereIn('status', ['approved', 'shipped'])->orderBy('id')->pluck('shipping_payer')->all());
        $this->assertTrue(SampleRequest::where('status', 'delivered')->firstOrFail()->histories()->count() === 4);
        $this->assertSame(1, QuoteRequest::whereNotNull('user_id')->count());

        // Jumlah sampel (ASUMSI A-112): hanya sampel yang disetujui/dikirim/diterima punya jumlah disetujui.
        $items = \App\Models\SampleRequestItem::with('sampleRequest')->get();
        $this->assertSame(0, $items->whereNotNull('quantity')->count());
        foreach ($items as $item) {
            $approved = in_array($item->sampleRequest->status, ['approved', 'shipped', 'delivered'], true);
            $this->assertSame($approved, $item->approved_quantity !== null, $item->sampleRequest->status);
        }
        $history = SampleRequest::where('status', 'shipped')->firstOrFail()->histories()->where('to_status', 'approved')->firstOrFail();
        $this->assertSame(5, $history->meta['approvedItems'][0]['quantity']);
    }

    public function test_demo_seeder_backfills_old_demo_samples(): void
    {
        Storage::fake('public');
        Storage::fake('private');
        foreach ([UserSeeder::class, CustomerSeeder::class, CatalogSeeder::class, RequestDemoSeeder::class] as $seeder) {
            $this->seed($seeder);
        }
        // Bentuk demo lama: jumlah dari pemohon terisi, jumlah disetujui kosong, meta persetujuan tanpa approvedItems.
        \Illuminate\Support\Facades\DB::table('sample_request_items')->update(['quantity' => 7, 'approved_quantity' => null, 'approved_unit' => null]);
        \App\Models\RequestStatusHistory::where('to_status', 'approved')->get()->each(fn ($h) => $h->forceFill(['meta' => ['shippingPayer' => 'ikn']])->save());

        $this->seed(RequestDemoSeeder::class);
        $this->seed(RequestDemoSeeder::class);

        $delivered = SampleRequest::where('status', 'delivered')->firstOrFail();
        $this->assertEquals(7.0, $delivered->items()->first()->approvedQuantity());
        $this->assertNull($delivered->items()->first()->quantity);
        $this->assertSame(0, \App\Models\SampleRequestItem::whereNotNull('quantity')->count());
        $this->assertNull(SampleRequest::where('status', 'new')->firstOrFail()->items()->first()->approved_quantity);
        $this->assertEquals(7, $delivered->histories()->where('to_status', 'approved')->firstOrFail()->meta['approvedItems'][0]['quantity']);
    }

    public function test_verifying_email_claims_guest_requests(): void
    {
        $product = \App\Models\Product::create([
            'slug' => 'resiprene-35', 'code' => 'RSP', 'category_id' => \App\Models\Category::create(['slug' => 'k', 'name' => ['id' => 'K'], 'is_active' => true])->id,
            'name' => ['id' => 'Resiprene 35'], 'price_mode' => 'fixed', 'price' => 1000, 'unit' => 'kg', 'moq' => 1, 'weight_gram' => 1000, 'is_taxable' => true, 'is_published' => true,
        ]);
        $this->postJson('/api/v1/quote-requests', [
            'companyName' => 'Rubber Co', 'businessType' => 'distributor',
            'companyAddress' => ['countryCode' => 'TH', 'province' => 'Bangkok', 'city' => 'Bangkok', 'addressLine' => 'Sukhumvit 1'],
            'picName' => 'Somchai', 'picPhone' => '+66812345678', 'picEmail' => 'somchai@rubber.example',
            'items' => [['productId' => $product->id, 'quantity' => 1]],
        ])->assertCreated();

        $user = $this->customer(['email' => 'somchai@rubber.example', 'email_verified_at' => null]);
        $service = app(RegistrationService::class);
        $this->assertTrue($service->verify($user, $service->hashFor($user)));

        $this->assertSame($user->id, QuoteRequest::firstOrFail()->user_id);
    }
}
