<?php

namespace App\Http\Requests\PublicSite;

use App\Models\ContactMessage;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreContactRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function attributes(): array
    {
        return ['categoryId' => __('contact.attributes.categoryId')];
    }

    public function messages(): array
    {
        return [
            'categoryId.required' => __('contact.category_required'),
            'categoryId.exists' => __('contact.category_inactive'),
        ];
    }

    public function rules(): array
    {
        return [
            // Kategori wajib dan harus aktif (ASUMSI A-114).
            'categoryId' => ['bail', 'required', 'integer', Rule::exists('contact_categories', 'id')->where('is_active', true)],
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'string', 'email', 'max:190'],
            'phone' => ['nullable', 'string', 'max:40', new \App\Rules\PhoneNumber()],
            'subject' => ['nullable', 'string', 'max:200'],
            'message' => ['required', 'string', 'max:5000'],
            'type' => ['nullable', Rule::in(ContactMessage::TYPES)],
            'productSlug' => ['nullable', 'string', 'max:160'],
        ];
    }
}
