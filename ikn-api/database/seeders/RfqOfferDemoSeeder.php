<?php

namespace Database\Seeders;

use App\Models\BankAccount;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\QuoteRequest;
use App\Models\RequestStatusHistory;
use App\Models\RfqOffer;
use App\Models\User;
use App\Services\Commerce\CheckoutService;
use App\Services\Commerce\RfqOfferService;
use App\Services\Requests\RequestNumberGenerator;
use App\Services\Requests\RequestWorkflow;
use App\Support\I18n;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Throwable;

/**
 * Penawaran harga demo dari RFQ (ASUMSI A-106) untuk customer Budi: satu RFQ dalam negosiasi (admin menawar, Budi
 * membalas, giliran admin) dan satu RFQ yang sudah menjadi order (penawaran disetujui lalu checkout Loco, menunggu
 * pembayaran). Semua langkah lewat RfqOfferService dan CheckoutService, jadi riwayat, status, dan stok sama dengan
 * pemakaian nyata. Idempoten: dilewati bila sudah ada penawaran. Email tidak dikirim.
 */
class RfqOfferDemoSeeder extends Seeder
{
    public function run(RequestNumberGenerator $numbers, RequestWorkflow $workflow, RfqOfferService $offers, CheckoutService $checkout): void
    {
        if (RfqOffer::exists()) {
            return;
        }
        $budi = User::where('email', 'buyer@coatingsolutions.co.id')->where('status', User::STATUS_ACTIVE)->first();
        $admin = User::where('email', 'penjualan@ptikn.com')->where('status', User::STATUS_ACTIVE)->first()
            ?? User::admins()->where('status', User::STATUS_ACTIVE)->orderBy('id')->first();
        $products = Product::whereIn('slug', ['rubber-membrane', 'rubber-coupling', 'rubber-flexible-joint', 'packing-pintu-rebusan', 'rubber-ring'])->get()->keyBy('slug');
        if (! $budi || ! $admin || $products->count() < 5) {
            return;
        }

        Mail::fake();
        $now = now();
        $budi->loadMissing('profile');
        $company = $budi->profile?->company ?: 'Coating Solutions Co.';
        $address = ['countryCode' => 'ID', 'provinceCode' => '31', 'regencyCode' => '31.75', 'province' => 'DKI Jakarta', 'city' => 'Kota Administrasi Jakarta Timur', 'addressLine' => 'Jl. Industri Raya No. 45, Pulogadung', 'postalCode' => '13920', 'lat' => -6.19, 'lng' => 106.905];

        try {
            // Negosiasi: admin menawar 3 hari lalu, Budi membalas harga membran kemarin, menunggu admin.
            $rfq = $this->at($now->copy()->subDays(4)->setTime(10, 0), fn () => $this->make($numbers, $workflow, $budi, $company, $address,
                'Butuh membran dan kopling karet untuk perbaikan pabrik bulan depan.',
                [[$products['rubber-membrane'], 20, 'Diameter 300 mm, tebal 5 mm'], [$products['rubber-coupling'], 10, null], [$products['packing-pintu-rebusan'], 2, null]]));
            $offer = $this->at($now->copy()->subDays(3)->setTime(14, 0), fn () => $offers->adminPropose($rfq, $admin, [
                ['productId' => $products['rubber-membrane']->id, 'qty' => 20, 'unitPrice' => 850000, 'note' => 'Dibuat sesuai gambar, waktu produksi 3 minggu.'],
                ['productId' => $products['rubber-coupling']->id, 'qty' => 10, 'unitPrice' => 420000],
                ['productId' => $products['packing-pintu-rebusan']->id, 'qty' => 2, 'unitPrice' => 1200000],
            ], null, null, 'Harga belum termasuk ongkos kirim.'));
            $this->at($now->copy()->subDay()->setTime(9, 30), function () use ($offers, $rfq, $offer, $budi) {
                $membrane = $offer->lines()->orderBy('sort_order')->firstOrFail();

                return $offers->customerCounter($rfq->fresh(), $offer->fresh(), $budi, [['lineId' => $membrane->id, 'unitPrice' => 780000]], 'Untuk 20 pcs kami minta harga membran Rp 780.000.');
            });

            // Sudah dipesan: penawaran disetujui 6 hari lalu lalu checkout Loco (menunggu pembayaran).
            $method = PaymentMethod::active()->where('type', PaymentMethod::TYPE_MANUAL_TRANSFER)->orderBy('sort_order')->first();
            $bank = BankAccount::active()->forCurrency('IDR')->orderBy('sort_order')->first();
            $ordered = $this->at($now->copy()->subDays(7)->setTime(11, 0), fn () => $this->make($numbers, $workflow, $budi, $company, $address,
                'Kebutuhan sambungan pipa dan ring untuk stasiun rebusan.',
                [[$products['rubber-flexible-joint'], 4, 'Flens 6 inci'], [$products['rubber-ring'], 200, null]]));
            $deal = $this->at($now->copy()->subDays(7)->setTime(15, 0), fn () => $offers->adminPropose($ordered, $admin, [
                ['productId' => $products['rubber-flexible-joint']->id, 'qty' => 4, 'unitPrice' => 2750000],
                ['productId' => $products['rubber-ring']->id, 'qty' => 200, 'unitPrice' => 32000],
            ]));
            $this->at($now->copy()->subDays(6)->setTime(9, 0), fn () => $offers->customerAccept($ordered->fresh(), $deal->fresh(), $budi));
            if ($method && $bank) {
                $this->at($now->copy()->subDays(6)->setTime(9, 20), fn () => $checkout->place($budi, [
                    'rfqOfferId' => $deal->id,
                    'deliveryTermCode' => 'loco',
                    'paymentMethodCode' => $method->code,
                    'bankAccountId' => $bank->id,
                    'note' => 'Sesuai penawaran '.$ordered->number.'.',
                ], 'seed:demo:rfq-offer-1'));
            }
        } catch (Throwable $e) {
            // Data demo bukan syarat aplikasi: prasyarat yang tidak ada (term Loco, pabrik) cukup dicatat.
            $this->command?->warn('RfqOfferDemoSeeder: '.$e->getMessage());
        } finally {
            Carbon::setTestNow();
        }
    }

    /** RFQ baru milik customer (riwayat awal sama dengan RequestDemoSeeder). */
    private function make(RequestNumberGenerator $numbers, RequestWorkflow $workflow, User $customer, string $company, array $address, string $remark, array $items): QuoteRequest
    {
        return DB::transaction(function () use ($numbers, $workflow, $customer, $company, $address, $remark, $items) {
            $rfq = new QuoteRequest();
            $rfq->forceFill([
                'number' => $numbers->next(QuoteRequest::NUMBER_PREFIX, $rfq->getTable()),
                'status' => QuoteRequest::STATUS_NEW,
                'user_id' => $customer->id,
                'locale' => $customer->preferredLocale(),
                'company_name' => $company,
                'business_type' => 'manufacturer',
                'company_address' => $address,
                'pic_name' => $customer->name,
                'pic_phone' => $customer->profile?->phone ?: '+6281234567890',
                'pic_email' => $customer->email,
                'remark' => $remark,
                'tracking_token' => Str::random((int) config('requests.tracking_token_length', 48)),
                'source' => ['ip' => '127.0.0.1', 'userAgent' => 'seeder'],
                'status_changed_at' => now(),
            ])->save();
            foreach (array_values($items) as $index => [$product, $quantity, $note]) {
                $rfq->items()->create([
                    'product_id' => $product->id,
                    'product_slug' => $product->slug,
                    'product_name' => I18n::normalize($product->name),
                    'quantity' => $quantity,
                    'unit' => $product->unit,
                    'spec_note' => $note,
                    'sort_order' => $index,
                ]);
            }
            $workflow->record($rfq, null, QuoteRequest::STATUS_NEW, $customer, null, [], RequestStatusHistory::ACTOR_CUSTOMER);

            return $rfq;
        });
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
