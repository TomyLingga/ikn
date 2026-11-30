<?php

namespace App\Http\Requests\Admin;

use App\Models\QuoteRequest;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

// PUT /admin/quote-requests/{number}/status: status tujuan + catatan opsional (masuk riwayat dan email pemohon).
class UpdateQuoteRequestStatusRequest extends FormRequest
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

    public function rules(): array
    {
        return [
            'status' => ['required', 'string', Rule::in(QuoteRequest::STATUSES)],
            'note' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
