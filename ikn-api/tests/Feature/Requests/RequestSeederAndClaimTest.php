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
