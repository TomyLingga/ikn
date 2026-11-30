<?php

namespace Database\Seeders;

use App\Models\Product;
use App\Models\Region;
use App\Models\QuoteRequest;
use App\Models\RequestStatusHistory;
use App\Models\SampleRequest;
use App\Models\User;
use App\Services\Requests\RequestNumberGenerator;
use App\Services\Requests\RequestWorkflow;
use App\Services\Requests\SampleRequestService;
use App\Support\I18n;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

/**
 * Permintaan penawaran (RFQ) dan sampel demo di berbagai status (ASUMSI A-100, A-101). Idempoten: dilewati bila
 * sudah ada permintaan. Baris dibuat langsung (tanpa validasi wilayah agar jalan tanpa RegionSeeder), perubahan
 * status lewat RequestWorkflow/SampleRequestService agar riwayat sama dengan pemakaian nyata. Email tidak dikirim.
 *
 * Sampel (ASUMSI A-112): pemohon tidak mengisi jumlah; sampel yang disetujui/dikirim/diterima punya jumlah disetujui
 * dari tim IKN. DB yang sudah berisi demo versi lama dirapikan sekali oleh backfillSampleQuantities() (hanya baris
 * buatan seeder, source.userAgent = seeder).
 */
class RequestDemoSeeder extends Seeder
{
    private ?User $admin = null;

    public function run(RequestNumberGenerator $numbers, RequestWorkflow $workflow, SampleRequestService $samples): void
    {
        if (QuoteRequest::exists() || SampleRequest::exists()) {
            $this->backfillSampleQuantities();

            return;
        }

        $products = Product::whereIn('slug', ['resiprene-35', 'sarung-egrek', 'rubber-membrane', 'packing-pintu-rebusan', 'sepatu-boots'])->get()->keyBy('slug');
        if ($products->isEmpty()) {
            return;
        }

        Mail::fake();
        $this->admin = User::where('email', 'penjualan@ptikn.com')->where('status', User::STATUS_ACTIVE)->first()
            ?? User::admins()->orderBy('id')->first();
        $budi = User::where('email', 'buyer@coatingsolutions.co.id')->first();
        $siti = User::where('email', 'purchasing@mitrakimia.co.id')->first();
        $ahmad = User::where('email', 'buyer@rubbertrade.example')->first();
        $now = now();

        $medan = ['countryCode' => 'ID', 'provinceCode' => '12', 'regencyCode' => '12.71', 'province' => 'Sumatera Utara', 'city' => 'Kota Medan', 'addressLine' => 'Jl. Kawasan Industri Medan II No. 18', 'postalCode' => '20242', 'lat' => 3.676, 'lng' => 98.692];
        $bekasi = ['countryCode' => 'ID', 'provinceCode' => '32', 'regencyCode' => '32.75', 'province' => 'Jawa Barat', 'city' => 'Kota Bekasi', 'addressLine' => 'Jl. Raya Narogong Km 7', 'postalCode' => '17116', 'lat' => -6.296, 'lng' => 106.989];
        $jakarta = ['countryCode' => 'ID', 'provinceCode' => '31', 'regencyCode' => '31.75', 'province' => 'DKI Jakarta', 'city' => 'Kota Administrasi Jakarta Timur', 'addressLine' => 'Jl. Industri Raya No. 45, Pulogadung', 'postalCode' => '13920', 'lat' => -6.19, 'lng' => 106.905];
        $surabaya = ['countryCode' => 'ID', 'provinceCode' => '35', 'regencyCode' => '35.78', 'province' => 'Jawa Timur', 'city' => 'Kota Surabaya', 'addressLine' => 'Jl. Rungkut Industri III No. 12', 'postalCode' => '60293', 'lat' => -7.33, 'lng' => 112.76];
        $shahAlam = ['countryCode' => 'MY', 'provinceCode' => null, 'regencyCode' => null, 'province' => 'Selangor', 'city' => 'Shah Alam', 'addressLine' => 'Lot 12, Jalan Perusahaan 2, Seksyen 15', 'postalCode' => '40200', 'lat' => 3.07, 'lng' => 101.52];

        // Nama wilayah dari tabel regions bila sudah diimpor (RegionSeeder), selain itu nama tertulis di atas.
        [$medan, $bekasi, $jakarta, $surabaya] = array_map(fn (array $a) => $this->regionNames($a), [$medan, $bekasi, $jakarta, $surabaya]);

        try {
            // ---- RFQ ----
            // Baru dari tamu (2 jam lalu): Resiprene 35 untuk kebutuhan bulanan.
            $this->at($now->copy()->subHours(2), fn () => $this->make(QuoteRequest::class, $numbers, $workflow, null, [
                'company_name' => 'PT Cat Pelindung Nusantara', 'business_type' => 'manufacturer', 'company_address' => $bekasi,
                'pic_name' => 'Rizky Pratama', 'pic_phone' => '+6281288899900', 'pic_email' => 'rizky@catpelindung.co.id',
                'remark' => 'Mohon penawaran untuk kebutuhan rutin bulanan, termasuk lead time dan CoA terbaru.',
            ], [[$products->get('resiprene-35'), 5000, 'Kemasan karung 25 kg']]));

            // Diproses (customer Budi, kemarin).
            if ($budi) {
                $rfq = $this->at($now->copy()->subDay()->setTime(9, 15), fn () => $this->make(QuoteRequest::class, $numbers, $workflow, $budi, [
                    'company_name' => 'PT Coating Solutions Indonesia', 'business_type' => 'manufacturer', 'company_address' => $jakarta,
                    'pic_name' => $budi->name, 'pic_phone' => '+6281234567890', 'pic_email' => $budi->email,
                    'remark' => 'Untuk proyek pelapisan tangki, butuh dua spesifikasi.',
                ], [[$products->get('resiprene-35'), 2000, null], [$products->get('rubber-membrane'), 40, 'Diameter 300 mm, tebal 5 mm']]));
                $this->at($now->copy()->subDay()->setTime(13, 40), fn () => $workflow->transition($rfq, QuoteRequest::STATUS_IN_PROGRESS, $this->admin, 'Harga membran sedang dihitung bagian produksi.'));
            }

            // Selesai (tamu luar negeri, 20 hari lalu).
            $closed = $this->at($now->copy()->subDays(20)->setTime(10, 0), fn () => $this->make(QuoteRequest::class, $numbers, $workflow, null, [
                'company_name' => 'Asia Rubber Trade Pte. Ltd.', 'business_type' => 'distributor', 'company_address' => array_merge($shahAlam, ['countryCode' => 'SG', 'province' => 'Singapore', 'city' => 'Singapore', 'addressLine' => '10 Jurong East Street 12', 'postalCode' => '609690', 'lat' => 1.333, 'lng' => 103.742]),
                'pic_name' => 'Maria Tan', 'pic_phone' => '+6596221122', 'pic_email' => 'maria.tan@asiarubbertrade.example',
                'remark' => 'Export price list for Singapore and Malaysia.',
            ], [[$products->get('resiprene-35'), 10000, null]]));
            $this->at($now->copy()->subDays(19)->setTime(9, 0), fn () => $workflow->transition($closed, QuoteRequest::STATUS_IN_PROGRESS, $this->admin));
            $this->at($now->copy()->subDays(15)->setTime(16, 0), fn () => $workflow->transition($closed, QuoteRequest::STATUS_CLOSED, $this->admin, 'Penawaran harga sudah dikirim ke email pemohon.'));

            // Dibatalkan (perkebunan, 9 hari lalu).
            $cancelled = $this->at($now->copy()->subDays(9)->setTime(11, 20), fn () => $this->make(QuoteRequest::class, $numbers, $workflow, null, [
                'company_name' => 'Kebun Sawit Makmur', 'business_type' => 'other', 'business_type_other' => 'Koperasi perkebunan', 'company_address' => $medan,
                'pic_name' => 'Hendra Siregar', 'pic_phone' => '+6281377712345', 'pic_email' => 'hendra.siregar@contoh.co.id',
            ], [[$products->get('sarung-egrek'), 500, null]]));
            $this->at($now->copy()->subDays(8)->setTime(10, 0), fn () => $workflow->transition($cancelled, QuoteRequest::STATUS_CANCELLED, $this->admin, 'Pemohon membeli lewat toko online.'));

            // ---- Sampel ----
            // Baru dari tamu (5 jam lalu), alamat kirim sama dengan alamat perusahaan.
            $this->at($now->copy()->subHours(5), fn () => $this->make(SampleRequest::class, $numbers, $workflow, null, [
                'company_name' => 'PT Tinta Cetak Mandiri', 'business_type' => 'manufacturer', 'company_address' => $surabaya,
                'pic_name' => 'Dewi Lestari', 'pic_phone' => '+6281855512345', 'pic_email' => 'dewi@tintacetak.co.id',
                'remark' => 'Untuk uji coba formula tinta.',
                'shipping_same_as_company' => true, 'shipping_address' => $surabaya,
            ], [[$products->get('resiprene-35'), 2, 'Sampel 1 kg per kantong']]));

            // Disetujui, ongkir ditanggung IKN (customer Siti, 3 hari lalu).
            if ($siti) {
                $approved = $this->at($now->copy()->subDays(3)->setTime(8, 30), fn () => $this->make(SampleRequest::class, $numbers, $workflow, $siti, [
                    'company_name' => 'PT Mitra Kimia', 'business_type' => 'distributor', 'company_address' => $surabaya,
                    'pic_name' => $siti->name, 'pic_phone' => '+6281332211000', 'pic_email' => $siti->email,
                    'shipping_same_as_company' => true, 'shipping_address' => $surabaya,
                ], [[$products->get('resiprene-35'), 1, null], [$products->get('packing-pintu-rebusan'), 2, null]]));
                $this->at($now->copy()->subDays(2)->setTime(10, 0), fn () => $samples->changeStatus($approved, ['status' => SampleRequest::STATUS_APPROVED, 'shippingPayer' => SampleRequest::PAYER_IKN, 'note' => 'Sampel kami siapkan minggu ini.', 'items' => $this->approvals($approved, [1, 2])], $this->admin));
            }

            // Dikirim, ongkir ditanggung pemohon (customer ekspor, 12 hari lalu).
            $export = $this->at($now->copy()->subDays(12)->setTime(14, 0), fn () => $this->make(SampleRequest::class, $numbers, $workflow, $ahmad, [
                'company_name' => 'Rubber Trade Sdn. Bhd.', 'business_type' => 'distributor', 'company_address' => $shahAlam,
                'pic_name' => $ahmad?->name ?? 'Ahmad Faizal', 'pic_phone' => '+60123456789', 'pic_email' => $ahmad?->email ?? 'buyer@rubbertrade.example',
                'shipping_same_as_company' => true, 'shipping_address' => $shahAlam,
            ], [[$products->get('resiprene-35'), 5, null]]));
            $this->at($now->copy()->subDays(11)->setTime(9, 0), fn () => $samples->changeStatus($export, ['status' => SampleRequest::STATUS_APPROVED, 'shippingPayer' => SampleRequest::PAYER_CUSTOMER, 'note' => 'Ongkir kurir internasional ditagih terpisah.', 'items' => $this->approvals($export, [5])], $this->admin));
            $this->at($now->copy()->subDays(9)->setTime(15, 0), fn () => $samples->changeStatus($export, ['status' => SampleRequest::STATUS_SHIPPED, 'courier' => 'DHL Express', 'trackingNumber' => '1234567890'], $this->admin));

            // Sudah diterima (customer Budi, 25 hari lalu).
            $delivered = $this->at($now->copy()->subDays(25)->setTime(10, 0), fn () => $this->make(SampleRequest::class, $numbers, $workflow, $budi, [
                'company_name' => 'PT Coating Solutions Indonesia', 'business_type' => 'manufacturer', 'company_address' => $jakarta,
                'pic_name' => $budi?->name ?? 'Budi Santoso', 'pic_phone' => '+6281234567890', 'pic_email' => $budi?->email ?? 'buyer@coatingsolutions.co.id',
                'shipping_same_as_company' => true, 'shipping_address' => $jakarta,
            ], [[$products->get('sepatu-boots'), 2, 'Ukuran 41 dan 42']]));
            $this->at($now->copy()->subDays(24)->setTime(9, 0), fn () => $samples->changeStatus($delivered, ['status' => SampleRequest::STATUS_APPROVED, 'shippingPayer' => SampleRequest::PAYER_IKN, 'items' => $this->approvals($delivered, [2])], $this->admin));
            $this->at($now->copy()->subDays(23)->setTime(14, 0), fn () => $samples->changeStatus($delivered, ['status' => SampleRequest::STATUS_SHIPPED, 'courier' => 'JNE', 'trackingNumber' => 'JNE0123456789'], $this->admin));
            $this->at($now->copy()->subDays(21)->setTime(11, 0), fn () => $samples->changeStatus($delivered, ['status' => SampleRequest::STATUS_DELIVERED], $this->admin));

            // Ditolak (tamu, 6 hari lalu).
            $rejected = $this->at($now->copy()->subDays(6)->setTime(16, 10), fn () => $this->make(SampleRequest::class, $numbers, $workflow, null, [
                'company_name' => 'CV Karya Teknik', 'business_type' => 'contractor', 'company_address' => $medan,
                'pic_name' => 'Agus Salim', 'pic_phone' => '+6281377711122', 'pic_email' => 'agus@karyateknik.example',
                'shipping_same_as_company' => true, 'shipping_address' => $medan,
            ], [[$products->get('rubber-membrane'), 10, null]]));
            $this->at($now->copy()->subDays(5)->setTime(9, 30), fn () => $samples->changeStatus($rejected, ['status' => SampleRequest::STATUS_REJECTED, 'note' => 'Ukuran yang diminta belum tersedia sebagai sampel.'], $this->admin));
        } finally {
            Carbon::setTestNow();
        }
    }

    /**
     * @param  class-string<QuoteRequest|SampleRequest>  $class
     * @param  array<int, array{0: ?Product, 1: float, 2: ?string}>  $items
     * @return QuoteRequest|SampleRequest
     */
    private function make(string $class, RequestNumberGenerator $numbers, RequestWorkflow $workflow, ?User $customer, array $attributes, array $items)
    {
        return DB::transaction(function () use ($class, $numbers, $workflow, $customer, $attributes, $items) {
            /** @var QuoteRequest|SampleRequest $model */
            $model = new $class();
            $model->forceFill($attributes + [
                'number' => $numbers->next($class::NUMBER_PREFIX, $model->getTable()),
                'status' => $class::STATUS_NEW,
                'user_id' => $customer?->id,
                'locale' => $customer ? $customer->preferredLocale() : ($attributes['company_address']['countryCode'] === 'ID' ? 'id' : 'en'),
                'tracking_token' => Str::random((int) config('requests.tracking_token_length', 48)),
                'source' => ['ip' => '127.0.0.1', 'userAgent' => 'seeder'],
                'status_changed_at' => now(),
            ])->save();

            foreach (array_values(array_filter($items, fn ($row) => $row[0] !== null)) as $index => [$product, $quantity, $note]) {
                $model->items()->create([
                    'product_id' => $product->id,
                    'product_slug' => $product->slug,
                    'product_name' => I18n::normalize($product->name),
                    // Sampel: jumlah dari pemohon tidak ada lagi; angka di tuple dipakai sebagai jumlah disetujui (approvals()).
                    'quantity' => $class === SampleRequest::class ? null : $quantity,
                    'unit' => $product->unit,
                    'spec_note' => $note,
                    'sort_order' => $index,
                ]);
            }

            $workflow->record($model, null, $class::STATUS_NEW, $customer, null, [], $customer ? RequestStatusHistory::ACTOR_CUSTOMER : RequestStatusHistory::ACTOR_GUEST);

            return $model;
        });
    }

    /** Isian `items` persetujuan sampel: jumlah per baris sesuai urutan baris, satuan = satuan produk. */
    private function approvals(SampleRequest $sample, array $quantities): array
    {
        return $sample->items()->get()->values()->map(fn ($item, $index) => [
            'id' => $item->id,
            'approvedQuantity' => $quantities[$index] ?? 1,
        ])->all();
    }

    /**
     * Demo versi lama (sebelum A-112): sampel buatan seeder yang sudah disetujui mendapat jumlah disetujui dari kolom
     * lama, lalu kolom jumlah dari pemohon dikosongkan; sampel yang belum/tidak disetujui hanya dikosongkan.
     * Idempoten: baris yang sudah rapi tidak berubah.
     */
    private function backfillSampleQuantities(): void
    {
        $samples = SampleRequest::query()->whereRaw("source->>'userAgent' = 'seeder'")->with(['items', 'histories'])->get();

        foreach ($samples as $sample) {
            $approved = in_array($sample->status, [SampleRequest::STATUS_APPROVED, SampleRequest::STATUS_SHIPPED, SampleRequest::STATUS_DELIVERED], true);
            $rows = [];

            foreach ($sample->items as $item) {
                if ($approved && $item->approved_quantity === null) {
                    $item->forceFill(['approved_quantity' => $item->quantity ?? 1, 'approved_unit' => $item->unit]);
                }
                if ($item->quantity !== null) {
                    $item->quantity = null;
                }
                if ($item->isDirty()) {
                    $item->save();
                }
                $rows[] = ['itemId' => $item->id, 'productName' => I18n::normalize($item->product_name), 'quantity' => $item->approvedQuantity(), 'unit' => $item->approved_unit];
            }

            $history = $approved ? $sample->histories->firstWhere('to_status', SampleRequest::STATUS_APPROVED) : null;
            if ($history && empty($history->meta['approvedItems'])) {
                $history->forceFill(['meta' => array_merge((array) $history->meta, ['approvedItems' => $rows])])->save();
            }
        }
    }

    private function regionNames(array $address): array
    {
        $names = Region::whereIn('code', [$address['provinceCode'], $address['regencyCode']])->pluck('name', 'code');

        return array_merge($address, [
            'province' => $names[$address['provinceCode']] ?? $address['province'],
            'city' => $names[$address['regencyCode']] ?? $address['city'],
        ]);
    }

    private function at(Carbon $time, callable $fn)
    {
        Carbon::setTestNow($time);
        try {
            return $fn();
        } finally {
            Carbon::setTestNow();
        }
    }
}
