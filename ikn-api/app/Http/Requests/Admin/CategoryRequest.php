<?php

namespace App\Http\Requests\Admin;

use App\Http\Requests\Concerns\CatalogAttributes;
use App\Support\I18n;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CategoryRequest extends FormRequest
{
    use CatalogAttributes;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $category = $this->route('category');

        return array_merge([
            'slug' => ['nullable', 'string', 'max:120', Rule::unique('categories', 'slug')->ignore($category?->id)],
            'imageMediaId' => ['nullable', 'integer', 'exists:media,id'],
            'sortOrder' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'isActive' => ['nullable', 'boolean'],
            // Prefix nomor invoice (ASUMSI A-102): wajib per kategori sejak 2026-11-30 (pengaturan checkout tidak lagi
            // punya prefix umum); minimal satu huruf/angka, spasi dan / di ujung dibuang controller.
            'invoicePrefix' => ['required', 'string', 'max:40', 'regex:#^[A-Za-z0-9/._ -]*$#', 'regex:#[A-Za-z0-9]#'],
        ], I18n::rules('name', true, 160), I18n::rules('description', false, 2000));
    }
}
