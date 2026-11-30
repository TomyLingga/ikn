<?php

namespace App\Http\Requests\Admin;

use App\Models\SampleRequest;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * PUT /admin/sample-requests/{number}/status. Disetujui = shippingPayer wajib; ditolak = note (alasan) wajib;
 * dikirim = courier + trackingNumber wajib, shippedAt opsional (bawaan sekarang).
 */
class UpdateSampleRequestStatusRequest extends FormRequest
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
            'status' => ['required', 'string', Rule::in(SampleRequest::STATUSES)],
            'note' => ['nullable', 'required_if:status,'.SampleRequest::STATUS_REJECTED, 'string', 'max:2000'],
            'shippingPayer' => ['nullable', 'required_if:status,'.SampleRequest::STATUS_APPROVED, Rule::in(SampleRequest::PAYERS)],
            'courier' => ['nullable', 'required_if:status,'.SampleRequest::STATUS_SHIPPED, 'string', 'max:80'],
            'trackingNumber' => ['nullable', 'required_if:status,'.SampleRequest::STATUS_SHIPPED, 'string', 'max:80'],
            'shippedAt' => ['nullable', 'date'],
            'deliveredAt' => ['nullable', 'date'],
        ];
    }
}
