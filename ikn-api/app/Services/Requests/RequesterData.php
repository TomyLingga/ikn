<?php

namespace App\Services\Requests;

use App\Models\CustomerAddress;
use App\Models\Product;
use App\Models\Region;
use App\Models\User;
use App\Support\Countries;
use App\Support\I18n;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;

/**
 * Blok data pemohon yang sama untuk RFQ dan sampel (ASUMSI A-100): perusahaan, jenis usaha, alamat perusahaan, PIC,
 * catatan, dan baris produk. Input sudah lolos Form Request (camelCase); kelas ini menormalkan ke kolom DB, memeriksa
 * rantai wilayah Indonesia, dan membekukan nama produk.
 */
class RequesterData
{
    public const INDONESIA = 'ID';

    /** @return array<string, string> kode => kode (urut config) */
    public static function businessTypeCodes(): array
    {
        return array_keys((array) config('requests.business_types', []));
    }

    /** Atribut kolom blok pemohon dari input tervalidasi. */
    public function attributes(array $data): array
    {
        $type = (string) $data['businessType'];

        return [
            'company_name' => trim((string) $data['companyName']),
            'business_type' => $type,
            'business_type_other' => $type === 'other' ? trim((string) ($data['businessTypeOther'] ?? '')) : null,
            'company_address' => $this->address((array) $data['companyAddress'], 'companyAddress'),
            'pic_name' => trim((string) $data['picName']),
            'pic_phone' => trim((string) $data['picPhone']),
            'pic_email' => strtolower(trim((string) $data['picEmail'])),
            'remark' => ($remark = trim((string) ($data['remark'] ?? ''))) !== '' ? $remark : null,
        ];
    }

    /**
     * Alamat tersimpan: {countryCode, provinceCode, regencyCode, province, city, addressLine, postalCode, lat, lng}.
     * Indonesia = provinsi + kabupaten/kota dari tabel regions (nama diambil dari kode); negara lain = teks bebas.
     *
     * @throws ValidationException bila kode wilayah tidak dikenal atau kabupaten bukan anak provinsi
     */
    public function address(array $input, string $field): array
    {
        $country = Countries::normalize($input['countryCode'] ?? '');
        $out = [
            'countryCode' => $country,
            'provinceCode' => null,
            'regencyCode' => null,
            'province' => null,
            'city' => null,
            'addressLine' => trim((string) ($input['addressLine'] ?? '')),
            'postalCode' => ($postal = trim((string) ($input['postalCode'] ?? ''))) !== '' ? $postal : null,
            'lat' => isset($input['lat']) && $input['lat'] !== '' ? round((float) $input['lat'], 6) : null,
            'lng' => isset($input['lng']) && $input['lng'] !== '' ? round((float) $input['lng'], 6) : null,
        ];

        if ($country === self::INDONESIA) {
            $provinceCode = (string) ($input['provinceCode'] ?? '');
            $regencyCode = (string) ($input['regencyCode'] ?? '');
            $regions = Region::query()->whereIn('code', [$provinceCode, $regencyCode])->get()->keyBy('code');
            $province = $regions->get($provinceCode);
            $regency = $regions->get($regencyCode);

            $errors = [];
            if (! $province || $province->level !== Region::LEVEL_PROVINCE) {
                $errors[$field.'.provinceCode'] = [__('requests.region_invalid')];
            }
            if (! $regency || $regency->level !== Region::LEVEL_REGENCY || Region::parentCodeFor($regencyCode) !== $provinceCode) {
                $errors[$field.'.regencyCode'] = [__('requests.region_invalid')];
            }
            if ($errors) {
                throw ValidationException::withMessages($errors);
            }

            $out['provinceCode'] = $provinceCode;
            $out['regencyCode'] = $regencyCode;
            $out['province'] = $province->name;
            $out['city'] = $regency->name;
        } else {
            $out['province'] = trim((string) ($input['province'] ?? ''));
            $out['city'] = trim((string) ($input['city'] ?? ''));
        }

        return $out;
    }

    /**
     * Baris produk: [{productId, quantity, specNote?}] → atribut item dengan snapshot nama/slug/satuan.
     * $withQuantity false (sampel, ASUMSI A-112): quantity disimpan null, jumlah diisi tim IKN saat menyetujui.
     *
     * @return array<int, array<string, mixed>>
     */
    public function items(array $rows, bool $withQuantity = true): array
    {
        $ids = array_map(fn ($row) => (int) $row['productId'], $rows);
        $products = Product::query()->whereIn('id', $ids)->where('is_published', true)->get()->keyBy('id');

        $out = [];
        foreach (array_values($rows) as $index => $row) {
            $product = $products->get((int) $row['productId']);
            if (! $product) {
                throw ValidationException::withMessages(['items.'.$index.'.productId' => [__('requests.product_invalid')]]);
            }
            $out[] = [
                'product_id' => $product->id,
                'product_slug' => $product->slug,
                'product_name' => I18n::normalize($product->name),
                'quantity' => $withQuantity ? round((float) $row['quantity'], 2) : null,
                'unit' => $product->unit,
                'spec_note' => ($note = trim((string) ($row['specNote'] ?? ''))) !== '' ? $note : null,
                'sort_order' => $index,
            ];
        }

        return $out;
    }

    /**
     * Isian awal formulir untuk customer yang login: profil perusahaan + alamat utama (atau alamat pertama).
     * Bentuknya sama dengan input formulir; field yang tidak diketahui dikosongkan.
     */
    public function prefill(User $user): array
    {
        $user->loadMissing('profile');
        $profile = $user->profile;
        /** @var CustomerAddress|null $address */
        $address = $user->addresses()->orderByDesc('is_default')->orderBy('id')->first();
        $country = Countries::normalize($profile?->country_code ?: self::INDONESIA);

        $companyAddress = [
            'countryCode' => $country,
            'provinceCode' => null,
            'regencyCode' => null,
            'province' => null,
            'city' => null,
            'addressLine' => (string) ($profile?->company_address ?? ''),
            'postalCode' => null,
            'lat' => null,
            'lng' => null,
        ];
        if ($country === self::INDONESIA && $address) {
            $names = $address->regionNames();
            $companyAddress = array_merge($companyAddress, [
                'provinceCode' => $address->province_code,
                'regencyCode' => $address->regency_code,
                'province' => $names['province'],
                'city' => $names['regency'],
                'addressLine' => $companyAddress['addressLine'] !== '' ? $companyAddress['addressLine'] : (string) $address->address_line,
                'postalCode' => $address->postal_code,
                'lat' => $address->latFloat(),
                'lng' => $address->lngFloat(),
            ]);
        }

        return [
            'companyName' => (string) ($profile?->company ?? ''),
            'businessType' => null,
            'businessTypeOther' => null,
            'companyAddress' => $companyAddress,
            'picName' => (string) $user->name,
            'picPhone' => (string) ($profile?->phone ?: Arr::get($address?->toArray() ?? [], 'phone', '')),
            'picEmail' => (string) $user->email,
        ];
    }
}
