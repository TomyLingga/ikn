<?php

namespace Tests\Feature\Commerce;

use App\Models\Category;
use App\Models\Order;
use App\Models\OrderProforma;
use App\Models\Product;
use App\Services\Commerce\CheckoutService;
use App\Services\Commerce\DocumentNumberTemplate;
use App\Services\Commerce\InvoiceNumberGenerator;
use App\Services\Commerce\ProformaService;
use App\Services\Payment\PaymentService;
use Database\Seeders\CatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\Support\CommerceFixtures;
use Tests\TestCase;

/**
 * Pola nomor invoice/proforma per kategori × pasar (ASUMSI A-113): token, bawaan, nomor urut 3 digit, reset bulanan vs
 * bingkai tahunan, kunci per bingkai, proforma dan invoice ekspor berbagi nomor urut, nomor lama tidak berubah.
 */
class InvoiceNumberTemplateTest extends TestCase
{
    use RefreshDatabase, CommerceFixtures;

    private Category $articles;

    private Category $resiprene;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function travelAt(string $moment): void
    {
        Carbon::setTestNow(Carbon::parse($moment, config('app.timezone')));
    }

    /** Dua kategori dengan pola bawaan pemilik + satu produk per kategori (harga IDR dan USD). */
    private function setUpCategories(): array
    {
        Mail::fake();
        $this->setUpCommerce();
        $this->setUpExport();
        $this->commerceSettings(['invoice_prefix' => 'PMS/X/INV/RA']);
        $this->articles = $this->makeCategory(['slug' => 'rubber-articles'] + CatalogSeeder::INVOICE_DOCUMENTS['rubber-articles']);
        $this->resiprene = $this->makeCategory(['slug' => 'resiprene'] + CatalogSeeder::INVOICE_DOCUMENTS['resiprene']);

        return [
            $this->makeProduct(['slug' => 'sarung-egrek', 'price_usd' => '10.60'], 10000, $this->articles),
            $this->makeProduct(['slug' => 'resiprene-35', 'price_usd' => '8.30', 'unit' => 'kg'], 10000, $this->resiprene),
        ];
    }

    private function exportOrder(Product $product): Order
    {
        return app(CheckoutService::class)->place($this->exporter, $this->exportCheckoutPayload($product, 1));
    }

    private function payExport(Order $order): Order
    {
        $payments = app(PaymentService::class);
        $payments->accept($payments->uploadProof($order, $this->proofFile(), null, $this->exporter), $this->superAdmin());

        return $order->fresh();
    }

    public function test_template_validation_rejects_bad_tokens_and_long_numbers(): void
    {
        $admin = $this->adminWith(['categories']);
        $valid = [
            'name' => ['id' => 'Resiprene'],
            'invoiceNumberLocal' => 'IKN.PPN/{romawi}/INV/PRPNE/L/{urut}/{tahun}',
            'invoiceNumberExport' => 'IKN.PPN/INV/PRPNE/{urut}/{tahun}',
            'proformaNumberExport' => 'IKN.PPN/PINV/PRPNE/{urut}/{tahun}',
        ];
        $bad = [
            'IKN/{nomor}/{tahun}' => 'unknown token',
            'IKN/{urut}/{tahun}/{urut}' => 'two sequences',
            'IKN/{tahun}' => 'no sequence',
            'IKN/{urut}/{romawi}' => 'no year',
            'IKN/{urut/{tahun}' => 'broken brace',
            'IKN#{urut}/{tahun}' => 'invalid character',
            str_repeat('A', 50).'/{urut}/{romawi}/{tahun}' => 'rendered number over 64 characters',
            '' => 'empty',
        ];
        foreach (array_keys($bad) as $template) {
            $this->actingAs($admin)->postJson('/api/v1/admin/categories', ['invoiceNumberLocal' => $template] + $valid)
                ->assertStatus(422)->assertJsonValidationErrors(['invoiceNumberLocal']);
        }
        // Proforma sama dengan invoice ekspor, atau tanpa bulan sementara invoice ekspor direset bulanan.
        $this->actingAs($admin)->postJson('/api/v1/admin/categories', ['proformaNumberExport' => $valid['invoiceNumberExport']] + $valid)
            ->assertStatus(422)->assertJsonValidationErrors(['proformaNumberExport']);
        $this->actingAs($admin)->postJson('/api/v1/admin/categories', ['invoiceNumberExport' => 'X/E/{urut}/{romawi}/{tahun}', 'proformaNumberExport' => 'X/PI/{urut}/{tahun}'] + $valid)
            ->assertStatus(422)->assertJsonValidationErrors(['proformaNumberExport']);
        $this->assertSame(0, Category::count());

        // 64 karakter pas (nomor urut 6 digit) masih diterima; kode format dan gambar diperiksa.
        $fits = str_repeat('A', 40).'/{urut}/{romawi}/{tahun}'; // 40 + 1 + 6 + 1 + 4 + 1 + 4 = 57
        $id = $this->actingAs($admin)->postJson('/api/v1/admin/categories', ['invoiceNumberLocal' => $fits, 'invoiceStyle' => 'contract', 'invoiceSignerName' => ' V.T. Moses  Situmorang ', 'invoiceSignerTitle' => 'Plt. Direktur', 'invoiceShowFooter' => false] + $valid)
            ->assertStatus(201)
            ->assertJsonPath('data.invoiceNumberLocal', $fits)
            ->assertJsonPath('data.invoiceNumberExport', $valid['invoiceNumberExport'])
            ->assertJsonPath('data.proformaNumberExport', $valid['proformaNumberExport'])
            ->assertJsonPath('data.invoiceStyle', 'contract')
            ->assertJsonPath('data.invoiceSignerName', 'V.T. Moses Situmorang')
            ->assertJsonPath('data.invoiceShowFooter', false)
            ->json('data');
        $this->assertArrayNotHasKey('invoicePrefix', $id);
        $id = $id['id'];
        $this->actingAs($admin)->putJson('/api/v1/admin/categories/'.$id, ['invoiceStyle' => 'fancy'] + $valid)
            ->assertStatus(422)->assertJsonValidationErrors(['invoiceStyle']);
        $pdf = $this->makeMedia('kop.pdf', 'documents');
        $pdf->forceFill(['mime' => 'application/pdf'])->save();
        $this->actingAs($admin)->putJson('/api/v1/admin/categories/'.$id, ['invoiceHeaderMediaId' => $pdf->id] + $valid)
            ->assertStatus(422)->assertJsonValidationErrors(['invoiceHeaderMediaId']);
        $kop = $this->makeMedia('kop.png', 'invoice');
        $this->actingAs($admin)->putJson('/api/v1/admin/categories/'.$id, ['invoiceHeaderMediaId' => $kop->id] + $valid)
            ->assertOk()->assertJsonPath('data.invoiceHeaderImage.id', $kop->id)
            ->assertJsonPath('data.invoiceStyle', 'contract'); // field yang tidak dikirim tidak berubah

        // Kop yang dipakai kategori tidak bisa dihapus dari media library.
        $this->actingAs($this->superAdmin())->deleteJson('/api/v1/admin/media/'.$kop->id)->assertStatus(409)->assertJsonPath('code', 'MEDIA_IN_USE');

        $this->app['auth']->forgetGuards();
        $public = $this->getJson('/api/v1/catalog/categories')->assertOk()->json('data.0');
        $this->assertArrayNotHasKey('invoiceNumberLocal', $public);
        $this->assertArrayNotHasKey('invoiceSignerName', $public);
    }

    public function test_seeder_and_data_migration_fill_owner_defaults(): void
    {
        // Basis data lama: dua kategori bawaan dengan prefix lama, satu kategori prefix ubahan admin, satu tanpa prefix,
        // satu yang sudah punya pola (tidak disentuh).
        $this->commerceSettings(['invoice_prefix' => 'PMS/X/INV/RA']);
        \Illuminate\Support\Facades\Storage::fake('public');
        $articles = Category::create(['slug' => 'rubber-articles', 'name' => ['id' => 'Barang Karet'], 'invoice_prefix' => 'PMS/X/INV/RA']);
        $resiprene = Category::create(['slug' => 'resiprene', 'name' => ['id' => 'Resiprene'], 'invoice_prefix' => 'RES']);
        $edited = Category::create(['slug' => 'lain', 'name' => ['id' => 'Lain'], 'invoice_prefix' => 'LAIN/INV']);
        $empty = Category::create(['slug' => 'kosong', 'name' => ['id' => 'Kosong']]);
        $done = Category::create(['slug' => 'sudah', 'name' => ['id' => 'Sudah'], 'invoice_number_local' => 'S/{urut}/{tahun}', 'invoice_number_export' => 'S/E/{urut}/{tahun}', 'proforma_number_export' => 'S/P/{urut}/{tahun}']);

        $migration = new \FillCategoryInvoiceDocuments();
        $migration->up();
        $migration->up(); // idempoten

        $articles->refresh();
        $this->assertSame('PMS/X/INV/RA/{urut}/{romawi}/{tahun}', $articles->invoice_number_local);
        $this->assertSame('PMS/X/INV/RA/E/{urut}/{romawi}/{tahun}', $articles->invoice_number_export);
        $this->assertSame('PMS/X/PINV/RA/E/{urut}/{romawi}/{tahun}', $articles->proforma_number_export);
        $this->assertSame(['sp', 'Amalia Nasution', 'SEVP Operation', true], [$articles->invoice_style, $articles->invoice_signer_name, $articles->invoice_signer_title, $articles->invoice_show_footer]);

        $resiprene->refresh();
        $this->assertSame('IKN.PPN/{romawi}/INV/PRPNE/L/{urut}/{tahun}', $resiprene->invoice_number_local);
        $this->assertSame('IKN.PPN/INV/PRPNE/{urut}/{tahun}', $resiprene->invoice_number_export);
        $this->assertSame('IKN.PPN/PINV/PRPNE/{urut}/{tahun}', $resiprene->proforma_number_export);
        $this->assertSame(['contract', 'V.T. Moses Situmorang', 'Plt. Direktur', false], [$resiprene->invoice_style, $resiprene->invoice_signer_name, $resiprene->invoice_signer_title, $resiprene->invoice_show_footer]);
        // Kop Resiprene diimpor dari aset seeder karena media library basis data lama belum punya.
        $this->assertSame('invoice-header-resiprene.png', $resiprene->invoiceHeader->original_name);

        $this->assertSame(['LAIN/INV/{urut}/{romawi}/{tahun}', 'LAIN/INV/E/{urut}/{romawi}/{tahun}', 'LAIN/INV/PI/E/{urut}/{romawi}/{tahun}', null],
            [$edited->fresh()->invoice_number_local, $edited->fresh()->invoice_number_export, $edited->fresh()->proforma_number_export, $edited->fresh()->invoice_signer_name]);
        $this->assertSame('PMS/X/INV/RA/{urut}/{romawi}/{tahun}', $empty->fresh()->invoice_number_local);
        $this->assertSame('S/{urut}/{tahun}', $done->fresh()->invoice_number_local);

        $migration->down();
        $this->assertNull($articles->fresh()->invoice_number_local);
        $this->assertNull($resiprene->fresh()->invoice_signer_name);
        $this->assertNull($resiprene->fresh()->invoice_header_media_id);
        $this->assertNull($edited->fresh()->invoice_number_export);
        $this->assertSame('S/{urut}/{tahun}', $done->fresh()->invoice_number_local);
    }

    public function test_catalog_seeder_sets_templates_signers_and_images(): void
    {
        \Illuminate\Support\Facades\Storage::fake('public');
        $this->seed(\Database\Seeders\MediaSeeder::class);
        $this->seed(\Database\Seeders\FactoryLocationSeeder::class);
        $this->seed(CatalogSeeder::class);
        $resiprene = Category::where('slug', 'resiprene')->first();
        $articles = Category::where('slug', 'rubber-articles')->first();

        $this->assertSame('IKN.PPN/INV/PRPNE/{urut}/{tahun}', $resiprene->invoice_number_export);
        $this->assertSame('invoice-header-resiprene.png', $resiprene->invoiceHeader->original_name);
        $this->assertNull($resiprene->invoice_footer_media_id);
        $this->assertFalse($resiprene->invoice_show_footer);
        $this->assertSame('PMS/X/PINV/RA/E/{urut}/{romawi}/{tahun}', $articles->proforma_number_export);
        $this->assertSame(['invoice-header.png', 'invoice-footer.png'], [$articles->invoiceHeader->original_name, $articles->invoiceFooter->original_name]);
        $this->assertSame('39139090', Product::where('slug', 'resiprene-35')->value('hs_code'));
        $this->assertNull(Product::where('slug', '!=', 'resiprene-35')->whereNotNull('hs_code')->value('slug'));
    }

    public function test_numbers_for_each_category_and_market_with_padding(): void
    {
        [$rubber, $resin] = $this->setUpCategories();
        $this->travelAt('2026-12-15 10:00');

        // Nomor lama tanpa nol depan di bingkai yang sama ikut dihitung: 77 → 078.
        $legacy = $this->placeOrder($rubber, 1);
        $legacy->forceFill(['invoice_number' => 'PMS/X/INV/RA/77/XII/2026'])->save();

        $localRubber = $this->payOrder($this->placeOrder($rubber, 1));
        $localResin = $this->payOrder($this->placeOrder($resin, 1));
        $exportRubber = $this->payExport($this->exportOrder($rubber));
        $exportResin = $this->payExport($this->exportOrder($resin));
        $exportResin2 = $this->payExport($this->exportOrder($resin));

        $this->assertSame('PMS/X/INV/RA/078/XII/2026', $localRubber->invoice_number);
        $this->assertSame('IKN.PPN/XII/INV/PRPNE/L/001/2026', $localResin->invoice_number);
        $this->assertSame('PMS/X/INV/RA/E/001/XII/2026', $exportRubber->invoice_number);
        $this->assertSame('IKN.PPN/INV/PRPNE/001/2026', $exportResin->invoice_number);
        $this->assertSame('IKN.PPN/INV/PRPNE/002/2026', $exportResin2->invoice_number);

        // Nomor urut lebih dari tiga digit tidak dipotong.
        $legacy->forceFill(['invoice_number' => 'IKN.PPN/INV/PRPNE/1233/2026'])->save();
        $this->assertSame('IKN.PPN/INV/PRPNE/1234/2026', $this->payExport($this->exportOrder($resin))->invoice_number);

        // Order lama tanpa kategori memakai pola turunan prefix cadangan.
        $orphan = $this->placeOrder($rubber, 1);
        $orphan->forceFill(['category_id' => null])->save();
        $this->assertSame('PMS/X/INV/RA/079/XII/2026', app(InvoiceNumberGenerator::class)->forOrder($orphan->fresh()));

        // API order memuat nomor invoice dan pola tidak bocor ke customer.
        $this->actingAs($this->exporter)->getJson('/api/v1/customer/orders/'.$exportResin->number)->assertOk()
            ->assertJsonPath('data.invoiceNumber', 'IKN.PPN/INV/PRPNE/001/2026');
    }

    public function test_month_token_resets_monthly_and_templates_without_month_run_per_year(): void
    {
        [$rubber] = $this->setUpCategories();
        $generator = app(InvoiceNumberGenerator::class);
        $local = $this->resiprene->invoice_number_local; // memuat {romawi}
        $export = $this->resiprene->invoice_number_export; // tanpa bulan
        $nov = Carbon::parse('2026-11-20 09:00', config('app.timezone'));
        $dec = Carbon::parse('2026-12-02 09:00', config('app.timezone'));
        $jan = Carbon::parse('2027-01-05 09:00', config('app.timezone'));

        $make = fn (string $number) => $this->placeOrder($rubber, 1)->forceFill(['invoice_number' => $number])->save();
        $make($generator->allocate($local, $nov)['number']);
        $make($generator->allocate($local, $nov)['number']);
        $make($generator->allocate($export, $nov)['number']);
        $make($generator->allocate($export, $nov)['number']);

        $this->assertSame('IKN.PPN/XII/INV/PRPNE/L/001/2026', $generator->allocate($local, $dec)['number']);
        $this->assertSame('IKN.PPN/XI/INV/PRPNE/L/003/2026', $generator->allocate($local, $nov)['number']);
        // Tanpa token bulan: tidak ada nomor ganda di bulan berikutnya, urutan berlanjut sampai ganti tahun.
        $this->assertSame('IKN.PPN/INV/PRPNE/003/2026', $generator->allocate($export, $dec)['number']);
        $this->assertSame('IKN.PPN/INV/PRPNE/001/2027', $generator->allocate($export, $jan)['number']);
        // {bulan} dua digit juga dihitung sebagai bulan.
        $this->assertSame('X/12/2026/001', $generator->allocate('X/{bulan}/{tahun}/{urut}', $dec)['number']);
        $this->assertTrue(DocumentNumberTemplate::hasMonth('X/{bulan}/{tahun}/{urut}'));
    }

    public function test_frame_lock_is_held_until_the_transaction_ends(): void
    {
        $this->setUpCategories();
        config(['database.connections.pgsql_probe' => config('database.connections.pgsql')]);
        $probe = DB::connection('pgsql_probe');
        $tryLock = fn (string $frame) => (bool) $probe->selectOne('SELECT pg_try_advisory_xact_lock(hashtext(?)) AS ok', [InvoiceNumberGenerator::LOCK_KEY.':'.$frame])->ok;
        $dec = Carbon::parse('2026-12-02 09:00', config('app.timezone'));

        // Test berjalan di transaksi RefreshDatabase: kunci bingkai dipegang sampai transaksi selesai, jadi koneksi kedua
        // yang menerbitkan nomor di bingkai yang sama menunggu; bingkai lain (bulan lain, pola lain) tidak terkunci.
        app(InvoiceNumberGenerator::class)->allocate($this->resiprene->invoice_number_local, $dec);
        $this->assertFalse($tryLock('IKN.PPN/XII/INV/PRPNE/L/{urut}/2026'));
        $this->assertTrue($tryLock('IKN.PPN/XI/INV/PRPNE/L/{urut}/2026'));
        $this->assertTrue($tryLock('PMS/X/INV/RA/{urut}/XII/2026'));

        // Proforma memakai kunci bingkai invoice ekspor (bukan bingkai pola proforma).
        $order = $this->exportOrder($this->makeProduct(['price_usd' => '8.30'], 50, $this->resiprene));
        app(InvoiceNumberGenerator::class)->reserveProforma($order, $dec);
        $this->assertFalse($tryLock('IKN.PPN/INV/PRPNE/{urut}/2026'));
        $probe->disconnect();
    }

    public function test_proforma_and_invoice_share_the_sequence_also_across_a_month_boundary(): void
    {
        [$rubber, $resin] = $this->setUpCategories();
        $admin = $this->adminWith(['orders']);
        $proformas = app(ProformaService::class);

        // Resiprene (tanpa bulan): proforma 9 Nov → invoice dengan nomor urut sama saat dibayar.
        $this->travelAt('2026-11-09 10:00');
        $resinOrder = $this->exportOrder($resin);
        $other = $this->exportOrder($resin);
        $this->assertSame('IKN.PPN/PINV/PRPNE/001/2026', $proformas->save($resinOrder, [], $admin)->number());
        // Revisi tidak mengubah nomor.
        $this->assertSame('IKN.PPN/PINV/PRPNE/001/2026 Rev.2', $proformas->save($resinOrder->fresh(), ['notes' => 'Rev'], $admin)->label());
        // Order ekspor lain tanpa proforma dibayar lebih dulu: mendapat nomor urut berikutnya, bukan 001.
        $this->assertSame('IKN.PPN/INV/PRPNE/002/2026', $this->payExport($other)->invoice_number);
        $this->travelAt('2026-11-13 10:00');
        $this->assertSame('IKN.PPN/INV/PRPNE/001/2026', $this->payExport($resinOrder->fresh())->invoice_number);

        // Barang karet (dengan bulan): proforma 30 Nov, dibayar 1 Des → invoice tetap periode November.
        $this->travelAt('2026-11-30 16:00');
        $rubberOrder = $this->exportOrder($rubber);
        $this->assertSame('PMS/X/PINV/RA/E/001/XI/2026', $proformas->save($rubberOrder, [], $admin)->number());
        $this->assertDatabaseHas('order_proformas', ['order_id' => $rubberOrder->id, 'sequence' => 1, 'sequence_frame' => 'PMS/X/INV/RA/E/{urut}/XI/2026']);
        $novLate = $this->exportOrder($rubber);
        $this->assertSame('PMS/X/INV/RA/E/002/XI/2026', $this->payExport($novLate)->invoice_number);
        $this->travelAt('2026-12-01 09:00');
        $decOrder = $this->exportOrder($rubber);
        $this->assertSame('PMS/X/INV/RA/E/001/XI/2026', $this->payExport($rubberOrder->fresh())->invoice_number);
        $this->assertSame('PMS/X/INV/RA/E/001/XII/2026', $this->payExport($decOrder)->invoice_number);

        // Pola invoice ekspor diubah setelah proforma terbit: nomor proforma tetap, invoice memakai urutan baru di pola baru.
        $this->travelAt('2026-12-02 09:00');
        $changed = $this->exportOrder($rubber);
        $pi = $proformas->save($changed, [], $admin)->number();
        $this->assertSame('PMS/X/PINV/RA/E/002/XII/2026', $pi);
        $this->articles->update(['invoice_number_export' => 'RA/EXP/{urut}/{romawi}/{tahun}']);
        $this->assertSame('RA/EXP/001/XII/2026', $this->payExport($changed->fresh())->invoice_number);
        $this->assertSame($pi, OrderProforma::where('order_id', $changed->id)->first()->number());

        // Lewat API admin: nomor proforma tampil di detail order, dokumen cetak memakai invoiceNumber dari order.
        $this->actingAs($admin)->getJson('/api/v1/admin/orders/'.$resinOrder->number)->assertOk()
            ->assertJsonPath('data.proforma.number', 'IKN.PPN/PINV/PRPNE/001/2026')
            ->assertJsonPath('data.invoiceNumber', 'IKN.PPN/INV/PRPNE/001/2026');
    }

    public function test_already_issued_numbers_stay_unchanged(): void
    {
        [$rubber] = $this->setUpCategories();
        $admin = $this->adminWith(['orders', 'categories']);
        $this->travelAt('2026-12-03 10:00');

        // Proforma lama (sebelum A-113): tanpa doc_number tetap "PI/{order}" juga setelah direvisi, dan invoicenya
        // mendapat nomor urut baru saat dibayar.
        $old = $this->exportOrder($rubber);
        OrderProforma::create(['order_id' => $old->id, 'revision' => 1, 'issued_at' => now()]);
        $revised = app(ProformaService::class)->save($old->fresh(), ['notes' => 'x'], $admin);
        $this->assertSame('PI/'.$old->number.' Rev.2', $revised->label());
        $this->assertNull($revised->doc_number);
        $this->assertSame('PMS/X/INV/RA/E/001/XII/2026', $this->payExport($old->fresh())->invoice_number);

        // Invoice yang sudah terbit tidak berubah saat pola kategori diubah.
        $paid = $this->payOrder($this->placeOrder($rubber, 1));
        $this->assertSame('PMS/X/INV/RA/001/XII/2026', $paid->invoice_number);
        $this->actingAs($admin)->putJson('/api/v1/admin/categories/'.$this->articles->id, [
            'name' => ['id' => 'Barang Karet'],
            'invoiceNumberLocal' => 'RA/{tahun}/{bulan}/{urut}',
            'invoiceNumberExport' => $this->articles->invoice_number_export,
            'proformaNumberExport' => $this->articles->proforma_number_export,
        ])->assertOk();
        $this->assertSame('PMS/X/INV/RA/001/XII/2026', $paid->fresh()->invoice_number);
        $this->assertSame('RA/2026/12/001', $this->payOrder($this->placeOrder($rubber, 1))->invoice_number);
    }

    /** Review T4: proforma setelah bayar memakai nomor urut invoice-nya; order IDR tidak punya proforma. */
    public function test_proforma_after_payment_reuses_the_invoice_sequence_and_idr_orders_have_none(): void
    {
        [$rubber, $resin] = $this->setUpCategories();
        $admin = $this->adminWith(['orders']);
        $this->travelAt('2026-12-15 10:00');

        $paid = $this->payExport($this->exportOrder($resin));
        $this->assertSame('IKN.PPN/INV/PRPNE/001/2026', $paid->invoice_number);
        $this->assertSame('IKN.PPN/PINV/PRPNE/001/2026', app(ProformaService::class)->save($paid, [], $admin)->number());
        // Seri invoice tidak bolong.
        $this->assertSame('IKN.PPN/INV/PRPNE/002/2026', $this->payExport($this->exportOrder($resin))->invoice_number);

        $local = $this->placeOrder($rubber, 1);
        $this->actingAs($admin)->putJson('/api/v1/admin/orders/'.$local->number.'/proforma', ['vesselName' => 'X'])
            ->assertStatus(409)->assertJsonPath('code', 'PROFORMA_NOT_ALLOWED');
        $this->actingAs($admin)->getJson('/api/v1/admin/orders/'.$local->number)->assertOk()->assertJsonPath('data.canEditProforma', false);
        $this->assertSame(0, OrderProforma::where('order_id', $local->id)->count());
        $this->assertSame('PMS/X/INV/RA/E/001/XII/2026', $this->payExport($this->exportOrder($rubber))->invoice_number);
    }

    /** Review T4: {urut} yang menempel ke angka ditolak agar seri antarkategori tidak bercampur. */
    public function test_sequence_token_must_not_touch_digits(): void
    {
        foreach (['INV/{tahun}{urut}', 'INV/{tahun}{bulan}{urut}', 'X/1{urut}/{tahun}', 'X/{urut}{tahun}', 'X/{urut}9/{tahun}'] as $template) {
            $this->assertSame('sequence_separator', DocumentNumberTemplate::error($template), $template);
        }
        foreach (['{urut}/X/{tahun}', 'INV/{romawi}{urut}/{tahun}', 'RA{urut}-{tahun}', 'IKN.PPN/INV/PRPNE/{urut}/{tahun}'] as $template) {
            $this->assertNull(DocumentNumberTemplate::error($template), $template);
        }
    }
}
