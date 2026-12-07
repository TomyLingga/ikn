<?php

namespace Tests\Feature\Commerce;

use App\Models\BankAccount;
use App\Models\ContactCategory;
use App\Models\Fee;
use App\Models\Order;
use App\Models\Page;
use App\Models\Product;
use App\Models\User;
use App\Models\Voucher;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * SEED_DEMO=false (server produksi): seeder hanya mengisi data dasar. Satu super admin, konten situs, katalog dan tabel
 * acuan; tanpa akun, pesanan, stok, ulasan, voucher, rekening, biaya, atau tarif ongkir contoh. Seeder tetap idempoten.
 */
class SeedWithoutDemoTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeding_without_demo_data_leaves_one_super_admin_and_no_sample_rows(): void
    {
        config(['ikn.seed.demo' => false]);

        $this->seed(DatabaseSeeder::class);
        $this->seed(DatabaseSeeder::class); // jalan ulang tidak menambah apa pun

        $this->assertSame(1, User::count());
        $this->assertTrue(User::firstOrFail()->isSuperAdmin());
        $this->assertSame(config('ikn.seed.super_admin_email'), User::firstOrFail()->email);

        foreach (['orders', 'payments', 'stock_movements', 'reviews', 'vouchers', 'bank_accounts', 'fees', 'shipping_zones', 'shipping_rates',
            'contact_messages', 'wbs_reports', 'quote_requests', 'sample_requests', 'rfq_offers', 'chat_messages', 'user_notifications', 'audit_logs', 'customer_addresses'] as $table) {
            $this->assertSame(0, DB::table($table)->count(), $table.' must stay empty');
        }
        $this->assertSame(0, Order::count() + Voucher::count() + BankAccount::count() + Fee::count());

        // Data dasar tetap ada.
        $this->assertGreaterThan(0, Page::count());
        $this->assertGreaterThan(0, Product::count());
        $this->assertSame(0, (int) Product::sum('stock_qty'));
        $this->assertSame(8, ContactCategory::count());
        $this->assertGreaterThan(0, DB::table('delivery_terms')->count());
        $this->assertGreaterThan(0, DB::table('payment_terms')->count());
        $this->assertGreaterThan(0, DB::table('factory_locations')->count());
        $this->assertGreaterThan(0, DB::table('menu_items')->count());
    }
}
