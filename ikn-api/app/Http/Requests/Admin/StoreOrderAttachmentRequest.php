<?php

namespace App\Http\Requests\Admin;

use App\Models\OrderAttachment;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

// POST /admin/orders/{number}/attachments (multipart): file (pdf/gambar ≤ ikn.commerce.attachment_max_kb), label?,
// kind? (general | signed_invoice, ASUMSI A-103; bawaan general).
class StoreOrderAttachmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'file' => ['required', 'file', 'max:'.(int) config('ikn.commerce.attachment_max_kb', 10240)],
            'label' => ['nullable', 'string', 'max:120'],
            'kind' => ['nullable', 'string', Rule::in(OrderAttachment::KINDS)],
        ];
    }

    public function attributes(): array
    {
        return ['file' => 'berkas', 'label' => 'keterangan', 'kind' => 'jenis lampiran'];
    }
}
