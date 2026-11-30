<?php

namespace App\Services\Commerce;

use App\Models\Setting;
use Illuminate\Validation\ValidationException;

/**
 * Pengaturan commerce (kontrak 11.5): disimpan di tabel settings grup "commerce" (key "commerce.<name>", is_public=false).
 * Default dari config('ikn.commerce.defaults'). Terpisah dari SettingsService (pengaturan situs company profile, ASUMSI A-29).
 */
class CommerceSettings
{
    public const GROUP = 'commerce';

    /** key => [tipe, min, max] */
    public const SCHEMA = [
        'payment_due_hours' => ['int', 1, 720],
        'unique_code_enabled' => ['bool', null, null],
        'tax_rate' => ['float', 0, 100],
        'price_includes_tax' => ['bool', null, null],
        'auto_complete_days' => ['int', 0, 90],
        'reminder_hours_before_due' => ['int', 0, 168],
        // Teks invoice (string, max = panjang maksimum). invoice_prefix = cadangan internal untuk order tanpa kategori
        // (order campuran lama); tidak tampil di API/admin sejak 2026-11-30 karena prefix diatur per kategori (A-102).
        'invoice_prefix' => ['string', 1, 40],
        'invoice_signer_name' => ['string', 0, 120],
        'invoice_signer_title' => ['string', 0, 120],
        'invoice_cc' => ['string', 0, 120],
        // Ongkir berbasis jarak (ASUMSI A-76): faktor jalan. Titik asal dan titik ambil Loco kini tabel factory_locations
        // (ASUMSI A-90); kunci lama shipping_origin_* / pickup_* dihapus migrasi 2026_11_04_000010.
        'shipping_road_factor' => ['float', 1, 3],
        // Ekspor (ASUMSI A-86): pajak untuk term ber-tax_profile export (bawaan 0) dan batas bayar order USD (jam).
        'export_tax_rate' => ['float', 0, 100],
        'export_payment_due_hours' => ['int', 1, 720],
        // Penawaran ongkir CIF (ASUMSI A-89): masa berlaku bawaan penawaran admin (hari) dan batas tunggu order
        // awaiting_freight tanpa kesepakatan sebelum dibatalkan otomatis (hari).
        'freight_quote_valid_days' => ['int', 1, 90],
        'freight_quote_max_days' => ['int', 1, 365],
        // Penawaran harga RFQ (ASUMSI A-106): masa berlaku bawaan penawaran admin dan batas terjauh valid_until (hari).
        'rfq_offer_valid_days' => ['int', 1, 90],
        'rfq_offer_max_days' => ['int', 1, 365],
        // Voucher boleh dipakai di order dari penawaran harga RFQ (bawaan true, 2026-11-30); mati = 409 VOUCHER_INVALID reason rfq_offer.
        'rfq_offer_allow_voucher' => ['bool', null, null],
        // Satu order boleh berisi produk dari beberapa pabrik asal (bawaan true, A-90); mati = 422 MIXED_FACTORIES (FactoryOrderRule).
        'allow_multi_factory_orders' => ['bool', null, null],
        // Termin pembayaran (ASUMSI A-97): pengingat otomatis orders:installment-remind. N hari sebelum jatuh tempo
        // (sekali) dan tiap N hari selama terlambat; 0 = pengingat jenis itu dimatikan.
        'installment_remind_before_days' => ['int', 0, 60],
        'installment_remind_overdue_days' => ['int', 0, 60],
    ];

    /** Nama kunci di JSON (camelCase) ↔ kunci setting (snake_case). */
    public const JSON_KEYS = [
        'paymentDueHours' => 'payment_due_hours',
        'uniqueCodeEnabled' => 'unique_code_enabled',
        'taxRate' => 'tax_rate',
        'priceIncludesTax' => 'price_includes_tax',
        'autoCompleteDays' => 'auto_complete_days',
        'reminderHoursBeforeDue' => 'reminder_hours_before_due',
        'invoiceSignerName' => 'invoice_signer_name',
        'invoiceSignerTitle' => 'invoice_signer_title',
        'invoiceCc' => 'invoice_cc',
        'shippingRoadFactor' => 'shipping_road_factor',
        'exportTaxRate' => 'export_tax_rate',
        'exportPaymentDueHours' => 'export_payment_due_hours',
        'freightQuoteValidDays' => 'freight_quote_valid_days',
        'freightQuoteMaxDays' => 'freight_quote_max_days',
        'rfqOfferValidDays' => 'rfq_offer_valid_days',
        'rfqOfferMaxDays' => 'rfq_offer_max_days',
        'rfqOfferAllowVoucher' => 'rfq_offer_allow_voucher',
        'allowMultiFactoryOrders' => 'allow_multi_factory_orders',
        'installmentRemindBeforeDays' => 'installment_remind_before_days',
        'installmentRemindOverdueDays' => 'installment_remind_overdue_days',
    ];

    /** @var array<string, mixed>|null cache per request */
    private ?array $cache = null;

    /** @return int|float|bool|string|null */
    public function get(string $key)
    {
        $all = $this->all();
        if (! array_key_exists($key, $all)) {
            throw new \InvalidArgumentException("Unknown commerce setting '{$key}'.");
        }

        return $all[$key];
    }

    /** Semua kunci (snake_case) dengan tipe yang sudah dicast. */
    public function all(): array
    {
        if ($this->cache !== null) {
            return $this->cache;
        }

        $stored = Setting::where('group', self::GROUP)->get()->keyBy('key');
        $out = [];
        foreach (self::SCHEMA as $key => [$type]) {
            $row = $stored[self::GROUP.'.'.$key] ?? null;
            $out[$key] = $this->cast($type, $row ? $row->value : $this->default($key));
        }

        return $this->cache = $out;
    }

    /** Bentuk JSON kontrak (camelCase). */
    public function toApi(): array
    {
        $all = $this->all();
        $out = [];
        foreach (self::JSON_KEYS as $json => $key) {
            $out[$json] = $all[$key];
        }

        return $out;
    }

    /**
     * Terima kunci camelCase (kontrak) atau snake_case; hanya kunci di skema yang disimpan (parsial boleh).
     *
     * @throws ValidationException
     */
    public function update(array $input): array
    {
        $errors = [];
        $clean = [];

        foreach ($input as $inputKey => $value) {
            $key = self::JSON_KEYS[$inputKey] ?? (array_key_exists($inputKey, self::SCHEMA) ? $inputKey : null);
            if ($key === null) {
                continue; // kunci asing diabaikan
            }
            [$type, $min, $max] = self::SCHEMA[$key];
            $jsonKey = array_search($key, self::JSON_KEYS, true) ?: $key;

            $casted = $this->validate($type, $value, $min, $max);
            if ($casted === null) {
                $errors[$jsonKey] = [__('catalog.setting_invalid', ['min' => $min, 'max' => $max])];
                continue;
            }
            $clean[$key] = $casted;
        }

        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        foreach ($clean as $key => $value) {
            Setting::putValue(self::GROUP.'.'.$key, $value, self::GROUP, false);
        }
        $this->cache = null;

        return $this->toApi();
    }

    /** Isi default untuk kunci yang belum ada (seeder). */
    public function seedDefaults(): void
    {
        foreach (self::SCHEMA as $key => $def) {
            $fullKey = self::GROUP.'.'.$key;
            if (! Setting::find($fullKey)) {
                Setting::putValue($fullKey, $this->default($key), self::GROUP, false);
            }
        }
        $this->cache = null;
    }

    public function forget(): void
    {
        $this->cache = null;
    }

    private function default(string $key)
    {
        return config('ikn.commerce.defaults.'.$key);
    }

    /** @return int|float|bool|string|null null = tidak valid */
    private function validate(string $type, $value, $min, $max)
    {
        switch ($type) {
            case 'string':
                $value = $value ?? ''; // input kosong dikirim sebagai null (ConvertEmptyStringsToNull)
                if (! is_string($value) && ! is_numeric($value)) {
                    return null;
                }
                $string = trim(preg_replace('/\s+/u', ' ', (string) $value));
                $length = mb_strlen($string);

                return ($min !== null && $length < $min) || ($max !== null && $length > $max) ? null : $string;
            case 'coord':
                // Koordinat boleh dikosongkan ('' = belum diatur); selain itu dibulatkan 6 desimal.
                if ($value === null || $value === '') {
                    return '';
                }
                if (! is_numeric($value)) {
                    return null;
                }
                $coord = round((float) $value, 6);

                return $coord < $min || $coord > $max ? null : $coord;
            case 'bool':
                $bool = filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);

                return $bool;
            case 'int':
                if (! is_numeric($value) || (int) $value != $value) {
                    return null;
                }
                $int = (int) $value;

                return ($min !== null && $int < $min) || ($max !== null && $int > $max) ? null : $int;
            case 'float':
                if (! is_numeric($value)) {
                    return null;
                }
                $float = round((float) $value, 2);

                return ($min !== null && $float < $min) || ($max !== null && $float > $max) ? null : $float;
        }

        return null;
    }

    /** @return int|float|bool|string */
    private function cast(string $type, $value)
    {
        switch ($type) {
            case 'coord':
                return $value === null || $value === '' ? null : (float) $value;
            case 'string':
                return (string) $value;
            case 'bool':
                return (bool) $value;
            case 'int':
                return (int) $value;
            case 'float':
                $float = (float) $value;

                return floor($float) == $float ? (int) $float : $float; // 11 tampil sebagai 11, 11.5 tetap 11.5
        }

        return $value;
    }
}
