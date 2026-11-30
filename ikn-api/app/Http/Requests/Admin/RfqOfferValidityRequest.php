<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;

// PUT /admin/quote-requests/{n}/offers/{id}/extend (validUntil wajib) dan POST .../accept (validUntil opsional, kosong =
// setting rfqOfferValidDays). Tanggal saja = akhir hari itu (zona aplikasi). ASUMSI A-106.
class RfqOfferValidityRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function attributes(): array
    {
        $attributes = __('offers.attributes');

        return is_array($attributes) ? $attributes : [];
    }

    public function rules(): array
    {
        return [
            'validUntil' => [$this->isMethod('put') ? 'required' : 'nullable', 'date'],
        ];
    }

    public function validUntil(): ?Carbon
    {
        return FreightQuoteRequest::parseValidUntil($this->validated()['validUntil'] ?? null);
    }
}
