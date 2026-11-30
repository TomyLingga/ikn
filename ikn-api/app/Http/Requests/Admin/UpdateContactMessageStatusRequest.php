<?php

namespace App\Http\Requests\Admin;

use App\Models\ContactMessage;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

// PUT /admin/contact-messages/{id}/status: status tindak lanjut (new|in_progress|done) + catatan internal opsional.
class UpdateContactMessageStatusRequest extends FormRequest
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
            'status' => ['required', 'string', Rule::in(ContactMessage::STATUSES)],
            'note' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
