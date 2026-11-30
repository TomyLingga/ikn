<?php

namespace App\Http\Requests\Admin;

use App\Http\Requests\Concerns\StatusChangeRules;
use App\Models\QuoteRequest;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

// PUT (atau POST multipart) /admin/quote-requests/{number}/status: status tujuan + catatan opsional (masuk riwayat dan
// email pemohon) + `attachments[]` opsional (ASUMSI A-112).
class UpdateQuoteRequestStatusRequest extends FormRequest
{
    use StatusChangeRules;

    public function rules(): array
    {
        return array_merge([
            'status' => ['required', 'string', Rule::in(QuoteRequest::STATUSES)],
            'note' => ['nullable', 'string', 'max:2000'],
        ], $this->attachmentRules());
    }
}
