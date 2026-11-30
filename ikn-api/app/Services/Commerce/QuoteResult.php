<?php

namespace App\Services\Commerce;

use App\Models\DeliveryTerm;
use App\Models\PaymentMethod;
use App\Models\PaymentTerm;
use App\Models\Product;
use App\Models\Voucher;
use App\Support\Money;

/**
 * Hasil OrderCalculator::quote() (kontrak internal BE-2 → BE-3). Semua uang integer satuan terkecil `currency`
 * (IDR rupiah bulat, USD sen; ASUMSI A-86).
 *
 * items[]: { product: Product, qty, unitPrice, basePrice, promoApplied, lineTotal, discountAmount, taxAmount, weightGram, volumeCm3, factory: ?FactoryLocation }
 * shipping: { rateId, zoneId, label{id,en}, eta{id,en}|null, amount, type, available, distanceKm, weightGram, volumeCm3, breakdown, origins[]?, destinationPort? } | null
 *   origins[] (tarif zona, ASUMSI A-90): { factory {code, name}, weightGram, volumeCm3, distanceKm, amount, breakdown } per pabrik asal
 *   type: flat|calculated (tarif zona), pickup|included (baris sintetis term tanpa ongkir, rateId/zoneId null), atau
 *   quoted (CIF, ASUMSI A-89: amount 0 sementara + warning freight_quote_pending; ongkir final dari penawaran admin)
 */
final class QuoteResult
{
    /** Mata uang semua angka di hasil ini: dari pasar customer (export = USD). */
    public string $currency = Money::CURRENCY_IDR;

    /** @var array<int, array> */
    public array $items = [];

    /** Kategori produk order (ASUMSI A-102): satu kategori per order, disimpan di orders.category_id saat checkout. */
    public ?int $categoryId = null;

    /** Penawaran harga RFQ yang diterima (ASUMSI A-106) bila quote/checkout memakai harga terkunci; null untuk keranjang biasa. */
    public ?int $rfqOfferId = null;

    /** Cara serah terima yang dipakai (ASUMSI A-85); null bila pemanggil memakai jalur zona lama. */
    public ?DeliveryTerm $deliveryTerm = null;

    /** Syarat pembayaran yang dipilih (ASUMSI A-87); null bila tidak dikirim/pasar lokal. */
    public ?PaymentTerm $paymentTerm = null;

    public int $subtotal = 0;

    public int $discountTotal = 0;

    public ?Voucher $voucher = null;

    public ?array $shipping = null;

    /** @var array<int, array> tarif yang berlaku untuk alamat (kosong bila tanpa alamat) */
    public array $availableShippingRates = [];

    public int $shippingTotal = 0;

    /** @var array<int, array{id:int, name:array, type:string, amount:int}> */
    public array $fees = [];

    public int $feeTotal = 0;

    /** @var int|float persen, mis. 11 */
    public $taxRate = 0;

    public bool $priceIncludesTax = true;

    public int $taxTotal = 0;

    public ?PaymentMethod $paymentMethod = null;

    /** Kode unik wajib dibuat saat order disimpan (manual_transfer + setting aktif). */
    public bool $uniqueCodeRequired = false;

    /** Kode unik sementara (1–999) atau 0; BE-3 mengganti lewat withUniqueCode() setelah cek keunikan harian. */
    public int $uniqueCode = 0;

    public int $grandTotal = 0;

    public int $weightGram = 0;

    /** Total volume kemasan (cm³) dari dimensi produk × qty; 0 bila dimensi belum diisi (ASUMSI A-76). */
    public int $volumeCm3 = 0;

    /** @var string[] */
    public array $warnings = [];

    /**
     * Rincian warning (ASUMSI A-90): mis. factory_location_unset => { factoryCodes: string[] }.
     *
     * @var array<string, array>
     */
    public array $warningMeta = [];

    /**
     * Titik ambil Loco per pabrik asal item (ASUMSI A-90); kosong untuk term lain.
     *
     * @var array<int, array{code:string, name:array, label:string, address:string, lat:?float, lng:?float, items:string[]}>
     */
    public array $pickupPoints = [];

    /** Total tanpa kode unik (dasar bagi BE-3 untuk menambahkan kode unik final). */
    public function grandTotalBeforeUniqueCode(): int
    {
        return $this->grandTotal - $this->uniqueCode;
    }

    /** Ganti kode unik (0 = tanpa kode) dan hitung ulang grandTotal. */
    public function withUniqueCode(int $code): self
    {
        $base = $this->grandTotalBeforeUniqueCode();
        $this->uniqueCode = max(0, min(999, $code));
        $this->grandTotal = $base + $this->uniqueCode;

        return $this;
    }

    /** @return array<int, array{key:string, label:array, percent:int|float, trigger:string, dueDays:int, amount:int}> */
    public function installmentPreview(): array
    {
        $rows = $this->paymentTerm?->installmentRows() ?? [];
        if ($rows === [] || Money::isIdr($this->currency)) {
            return [];
        }
        $amounts = InstallmentSchedule::amounts($this->grandTotal, $rows);

        return array_map(fn (array $row, int $amount) => $row + ['amount' => $amount], $rows, $amounts);
    }

    /** @return int[] id kategori item (unik) */
    public function categoryIds(): array
    {
        return array_values(array_unique(array_map(fn ($item) => (int) $item['product']->category_id, $this->items)));
    }

    /** Bentuk respons POST /cart/quote (kontrak bagian 9 + availableShippingRates, fees). */
    public function toArray(): array
    {
        return [
            'currency' => $this->currency,
            'items' => array_map(fn (array $item) => self::itemToArray($item), $this->items),
            'categoryId' => $this->categoryId,
            'rfqOfferId' => $this->rfqOfferId,
            'subtotal' => $this->subtotal,
            'discountTotal' => $this->discountTotal,
            'voucher' => $this->voucher ? $this->voucher->toSummary() : null,
            'deliveryTerm' => $this->deliveryTerm?->toPublicArray(),
            'paymentTerm' => $this->paymentTerm?->toPublicArray(),
            // Pratinjau termin (ASUMSI A-97) dari grandTotal saat ini: [] untuk bayar penuh dan order rupiah. Untuk CIF
            // nominalnya masih tanpa ongkir (warning freight_quote_pending) dan dihitung ulang saat ongkir disepakati.
            'installments' => $this->installmentPreview(),
            'shipping' => $this->shipping,
            'availableShippingRates' => $this->availableShippingRates,
            'shippingTotal' => $this->shippingTotal,
            'fees' => $this->fees,
            'feeTotal' => $this->feeTotal,
            'taxRate' => $this->taxRate,
            'priceIncludesTax' => $this->priceIncludesTax,
            'taxTotal' => $this->taxTotal,
            'paymentMethodCode' => $this->paymentMethod?->code,
            'uniqueCodeRequired' => $this->uniqueCodeRequired,
            'uniqueCode' => $this->uniqueCode,
            'grandTotal' => $this->grandTotal,
            'weightGram' => $this->weightGram,
            'volumeCm3' => $this->volumeCm3,
            'warnings' => $this->warnings,
            'warningMeta' => (object) $this->warningMeta,
            'pickupPoints' => $this->pickupPoints,
        ];
    }

    public static function itemToArray(array $item): array
    {
        /** @var Product $product */
        $product = $item['product'];

        return [
            'productId' => $product->id,
            'productSlug' => $product->slug,
            'code' => $product->code,
            'name' => $product->name,
            'unit' => $product->unit,
            'image' => $product->primaryImageUrl(),
            'categoryId' => (int) $product->category_id,
            'qty' => $item['qty'],
            'moq' => (int) $product->moq,
            'unitPrice' => $item['unitPrice'],
            'basePrice' => $item['basePrice'],
            'promoApplied' => $item['promoApplied'],
            'lineTotal' => $item['lineTotal'],
            'discountAmount' => $item['discountAmount'],
            'taxAmount' => $item['taxAmount'],
            'isTaxable' => (bool) $product->is_taxable,
            'weightGram' => $item['weightGram'],
            'available' => $product->available,
            // Pabrik asal (ASUMSI A-90): { code, name } atau null bila belum ada pabrik sama sekali.
            'factory' => isset($item['factory']) ? $item['factory']->toBrief() : null,
        ];
    }
}
