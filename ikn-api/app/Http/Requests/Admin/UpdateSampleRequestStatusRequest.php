<?php

namespace App\Http\Requests\Admin;

use App\Http\Requests\Concerns\StatusChangeRules;
use App\Models\SampleRequest;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * PUT (atau POST multipart) /admin/sample-requests/{number}/status. Disetujui = shippingPayer + jumlah sampel per baris
 * wajib (`items[{id, approvedQuantity, approvedUnit?}]`, satuan bawaan = satuan produk; ASUMSI A-112); ditolak = note
 * (alasan) wajib; dikirim = courier + trackingNumber wajib, shippedAt opsional (bawaan sekarang). `attachments[]`
 * opsional di semua transisi.
 */
class UpdateSampleRequestStatusRequest extends FormRequest
{
    use StatusChangeRules;

    public function rules(): array
    {
        return array_merge([
            'status' => ['required', 'string', Rule::in(SampleRequest::STATUSES)],
            'note' => ['nullable', 'required_if:status,'.SampleRequest::STATUS_REJECTED, 'string', 'max:2000'],
            'shippingPayer' => ['nullable', 'required_if:status,'.SampleRequest::STATUS_APPROVED, Rule::in(SampleRequest::PAYERS)],
            'items' => ['nullable', 'required_if:status,'.SampleRequest::STATUS_APPROVED, 'array', 'max:'.(int) config('requests.max_items', 20)],
            'items.*' => ['array'],
            'items.*.id' => ['required', 'integer', 'distinct'],
            // min 0.01 with at most 2 decimals: stored as decimal(15,2), so 0.004 would round to 0 after passing gt:0
            'items.*.approvedQuantity' => ['required', 'numeric', 'min:0.01', 'max:999999999', 'regex:/^\d+(\.\d{1,2})?$/'],
            'items.*.approvedUnit' => ['nullable', 'string', 'max:20'],
            'courier' => ['nullable', 'required_if:status,'.SampleRequest::STATUS_SHIPPED, 'string', 'max:80'],
            'trackingNumber' => ['nullable', 'required_if:status,'.SampleRequest::STATUS_SHIPPED, 'string', 'max:80'],
            'shippedAt' => ['nullable', 'date'],
            'deliveredAt' => ['nullable', 'date'],
        ], $this->attachmentRules());
    }
}
