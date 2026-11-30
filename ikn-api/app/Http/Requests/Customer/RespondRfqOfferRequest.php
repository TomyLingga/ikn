<?php

namespace App\Http\Requests\Customer;

use Illuminate\Foundation\Http\FormRequest;

// Jawaban customer atas penawaran harga RFQ (ASUMSI A-106). reject: reason wajib. counter: lines[{lineId, unitPrice}]
// (harga satuan satuan terkecil, baris yang tidak dikirim memakai harga admin) + note opsional. accept: tanpa body.
class RespondRfqOfferRequest extends FormRequest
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

    protected function prepareForValidation(): void
    {
        foreach (['reason', 'note'] as $field) {
            if (is_string($this->input($field))) {
                $this->merge([$field => trim($this->input($field))]);
            }
        }
    }

    public function rules(): array
    {
        $action = (string) $this->route()?->getActionMethod();

        if ($action === 'reject') {
            return ['reason' => ['required', 'string', 'max:1000']];
        }
        if ($action === 'counter') {
            return [
                'lines' => ['required', 'array', 'min:1', 'max:50'],
                'lines.*.lineId' => ['required', 'integer', 'min:1'],
                'lines.*.unitPrice' => ['required', 'integer', 'min:1', 'max:999999999999'],
                'note' => ['nullable', 'string', 'max:1000'],
            ];
        }

        return [];
    }
}
