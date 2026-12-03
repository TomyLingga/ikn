<?php

namespace App\Http\Requests\Admin;

use App\Exceptions\ApiException;
use App\Models\ContactMessage;
use App\Services\Contact\ContactAccess;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

// PUT /admin/contact-messages/{id}/status: status tindak lanjut (new|in_progress|done) + catatan internal opsional.
// `categoryId` opsional memindahkan pesan ke kategori lain (ASUMSI A-114); tujuannya boleh kategori yang tidak bisa
// dibuka admin ini (triase), tetapi harus kategori aktif atau kategori pesan saat ini.
class UpdateContactMessageStatusRequest extends FormRequest
{
    /**
     * Hak buka dicek di sini, sebelum validasi: pesan di kategori terlarang harus menjawab 404 seperti id yang tidak
     * ada, bukan 422 (yang membocorkan bahwa pesannya ada).
     */
    public function authorize(): bool
    {
        $message = $this->route('contactMessage');
        if ($message instanceof ContactMessage && ! app(ContactAccess::class)->canOpenMessage($this->user(), $message)) {
            throw ApiException::notFound();
        }

        return true;
    }

    public function attributes(): array
    {
        $attributes = __('requests.attributes');

        return (is_array($attributes) ? $attributes : []) + ['categoryId' => __('contact.attributes.categoryId')];
    }

    public function rules(): array
    {
        return [
            'status' => ['required', 'string', Rule::in(ContactMessage::STATUSES)],
            'note' => ['nullable', 'string', 'max:2000'],
            'categoryId' => ['nullable', 'integer', Rule::exists('contact_categories', 'id')],
        ];
    }
}
