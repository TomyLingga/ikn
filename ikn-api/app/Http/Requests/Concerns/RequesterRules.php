<?php

namespace App\Http\Requests\Concerns;

use App\Models\Region;
use App\Rules\PhoneNumber;
use App\Services\Requests\RequesterData;
use App\Support\Countries;
use Illuminate\Validation\Rule;

/**
 * Aturan blok pemohon bersama RFQ dan sampel (ASUMSI A-100). Input JSON camelCase, atau multipart dengan field
 * `payload` berisi JSON yang sama (agar lampiran bisa ikut dalam satu request). Nama atribut dari lang requests.php.
 */
trait RequesterRules
{
    public function authorize(): bool
    {
        return true;
    }

    public function attributes(): array
    {
        $attributes = __('requests.attributes');

        return is_array($attributes) ? $attributes : [];
    }

    /** Multipart: payload JSON digabung ke input; kode negara dan email dinormalkan. */
    protected function prepareRequesterInput(): void
    {
        $payload = $this->input('payload');
        if (is_string($payload) && $payload !== '') {
            $decoded = json_decode($payload, true);
            if (is_array($decoded)) {
                $this->merge($decoded);
            }
        }

        $merge = [];
        foreach (['companyAddress', 'shippingAddress'] as $field) {
            $address = $this->input($field);
            if (is_array($address) && isset($address['countryCode']) && is_string($address['countryCode'])) {
                $address['countryCode'] = Countries::normalize($address['countryCode']);
                $merge[$field] = $address;
            }
        }
        if (is_string($this->input('picEmail'))) {
            $merge['picEmail'] = strtolower(trim((string) $this->input('picEmail')));
        }
        $this->merge($merge);
    }

    /**
     * @param  bool  $withQuantity  false = permintaan sampel: jumlah ditentukan tim IKN (ASUMSI A-112). Kunci `quantity`
     *                              dari klien lama diterima tetapi diabaikan (tanpa aturan, jadi tidak ikut validated()).
     */
    protected function requesterRules(bool $withQuantity = true): array
    {
        $quantity = $withQuantity ? ['items.*.quantity' => ['required', 'numeric', 'gt:0', 'max:999999999']] : [];

        return array_merge([
            'companyName' => ['required', 'string', 'max:160'],
            'businessType' => ['required', 'string', Rule::in(RequesterData::businessTypeCodes())],
            'businessTypeOther' => ['nullable', 'required_if:businessType,other', 'string', 'max:120'],
            'picName' => ['required', 'string', 'max:120'],
            'picPhone' => ['required', 'string', 'max:40', new PhoneNumber()],
            'picEmail' => ['required', 'string', 'email', 'max:190'],
            'remark' => ['nullable', 'string', 'max:2000'],
            'items' => ['required', 'array', 'min:1', 'max:'.(int) config('requests.max_items', 20)],
            'items.*.productId' => ['required', 'integer'],
            'items.*.specNote' => ['nullable', 'string', 'max:1000'],
        ], $quantity, $this->addressRules('companyAddress', false));
    }

    /** Alamat: negara wajib; Indonesia = kode provinsi + kabupaten/kota; negara lain = teks provinsi/state + kota. */
    protected function addressRules(string $prefix, bool $pinRequired, bool $postalRequired = false): array
    {
        $code = ['nullable', 'string', 'max:16', 'regex:'.Region::CODE_PATTERN];
        $isIndonesia = $prefix.'.countryCode,'.RequesterData::INDONESIA;

        return [
            $prefix => ['required', 'array'],
            $prefix.'.countryCode' => ['required', 'string', 'size:2', Rule::in(Countries::codes())],
            $prefix.'.provinceCode' => array_merge(['required_if:'.$isIndonesia], $code),
            $prefix.'.regencyCode' => array_merge(['required_if:'.$isIndonesia], $code),
            $prefix.'.province' => ['nullable', 'required_unless:'.$isIndonesia, 'string', 'max:120'],
            $prefix.'.city' => ['nullable', 'required_unless:'.$isIndonesia, 'string', 'max:120'],
            $prefix.'.addressLine' => ['required', 'string', 'max:1000'],
            $prefix.'.postalCode' => [$postalRequired ? 'required' : 'nullable', 'string', 'max:12'],
            $prefix.'.lat' => [$pinRequired ? 'required' : 'nullable', 'numeric', 'between:-90,90'],
            $prefix.'.lng' => [$pinRequired ? 'required' : 'nullable', 'numeric', 'between:-180,180'],
        ];
    }
}
