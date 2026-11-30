<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;

// POST /admin/quote-requests/{number}/offers (ASUMSI A-106): baris produk 1..50 (qty bulat, harga satuan satuan terkecil
// mata uang penawaran), mata uang (wajib bila RFQ belum terhubung ke akun customer; selain itu mengikuti akun), validUntil
// opsional (kosong = setting rfqOfferValidDays), catatan. Kategori tunggal dan keberadaan produk diperiksa RfqOfferService.
class RfqOfferRequest extends FormRequest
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
        if (is_string($this->input('note'))) {
            $this->merge(['note' => trim($this->input('note'))]);
        }
        if (is_string($this->input('currency'))) {
            $this->merge(['currency' => strtoupper(trim($this->input('currency')))]);
        }
    }

    public function rules(): array
    {
        return [
            'currency' => ['nullable', 'string', 'in:IDR,USD'],
            'lines' => ['required', 'array', 'min:1', 'max:50'],
            'lines.*.productId' => ['required', 'integer', 'min:1'],
            'lines.*.qty' => ['required', 'integer', 'min:1', 'max:1000000000'],
            'lines.*.unitPrice' => ['required', 'integer', 'min:1', 'max:999999999999'],
            'lines.*.note' => ['nullable', 'string', 'max:500'],
            'validUntil' => ['nullable', 'date'],
            'note' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /** @return array<int, array{productId:int, qty:int, unitPrice:int, note:?string}> */
    public function lines(): array
    {
        return array_map(fn ($line) => [
            'productId' => (int) $line['productId'],
            'qty' => (int) $line['qty'],
            'unitPrice' => (int) $line['unitPrice'],
            'note' => $line['note'] ?? null,
        ], array_values($this->validated()['lines']));
    }

    public function validUntil(): ?Carbon
    {
        return FreightQuoteRequest::parseValidUntil($this->validated()['validUntil'] ?? null);
    }
}
