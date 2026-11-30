<?php

namespace App\Http\Requests\PublicSite;

use App\Http\Requests\Concerns\RequesterRules;
use Illuminate\Foundation\Http\FormRequest;

/**
 * POST /sample-requests (tamu atau customer login): blok pemohon + produk sampel + alamat kirim sampel.
 * `shippingSameAsCompany` = alamat kirim disalin dari alamat perusahaan (titik peta dan kode pos jadi wajib di sana).
 * Item sampel = produk + catatan saja; jumlah ditentukan tim IKN saat menyetujui (ASUMSI A-112). `items.*.quantity`
 * dari klien lama tidak ditolak, hanya diabaikan.
 */
class StoreSampleRequestRequest extends FormRequest
{
    use RequesterRules;

    protected function prepareForValidation(): void
    {
        $this->prepareRequesterInput();

        if ($this->boolean('shippingSameAsCompany') && is_array($this->input('companyAddress'))) {
            $this->merge(['shippingAddress' => $this->input('companyAddress')]);
        }
    }

    public function rules(): array
    {
        return array_merge(
            $this->requesterRules(false),
            ['shippingSameAsCompany' => ['nullable', 'boolean'], 'productSlug' => ['nullable', 'string', 'max:160']],
            $this->addressRules('shippingAddress', true, true)
        );
    }
}
