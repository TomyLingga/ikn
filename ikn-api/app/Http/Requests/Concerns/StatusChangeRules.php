<?php

namespace App\Http\Requests\Concerns;

use App\Services\Requests\RequestStatusAttachments;

/**
 * Bagian bersama ubah status permintaan RFQ/sampel oleh admin (ASUMSI A-112). Tanpa berkas: JSON lewat PUT. Dengan
 * berkas: multipart lewat POST ke path yang sama, field `payload` berisi JSON yang sama ditambah `attachments[]`
 * (PDF/gambar, maks. requests.status_attachment_max_files berkas, ukuran per berkas ikn.commerce.attachment_max_kb).
 */
trait StatusChangeRules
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

    protected function prepareForValidation(): void
    {
        $payload = $this->input('payload');
        if (is_string($payload) && $payload !== '') {
            $decoded = json_decode($payload, true);
            if (is_array($decoded)) {
                $this->merge($decoded);
            }
        }
    }

    protected function attachmentRules(): array
    {
        return [
            'attachments' => ['nullable', 'array', 'max:'.RequestStatusAttachments::maxFiles()],
            'attachments.*' => ['file', 'mimetypes:'.implode(',', RequestStatusAttachments::mimes()), 'max:'.RequestStatusAttachments::maxKb()],
        ];
    }

    public function messages(): array
    {
        $kb = RequestStatusAttachments::maxKb();
        $size = $kb >= 1024 ? round($kb / 1024).' MB' : $kb.' KB';

        return [
            'attachments.array' => __('requests.status_attachment_file'),
            'attachments.max' => __('requests.status_attachment_count', ['max' => RequestStatusAttachments::maxFiles()]),
            'attachments.*.file' => __('requests.status_attachment_file'),
            'attachments.*.uploaded' => __('requests.status_attachment_file'),
            'attachments.*.mimetypes' => __('requests.status_attachment_type'),
            'attachments.*.max' => __('requests.status_attachment_size', ['max' => $size]),
            'items.required_if' => __('requests.approved_items_required'),
        ];
    }
}
