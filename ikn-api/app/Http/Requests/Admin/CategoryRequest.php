<?php

namespace App\Http\Requests\Admin;

use App\Http\Requests\Concerns\CatalogAttributes;
use App\Models\Category;
use App\Models\Media;
use App\Services\Commerce\DocumentNumberTemplate;
use App\Support\I18n;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class CategoryRequest extends FormRequest
{
    use CatalogAttributes;

    /** Field pola nomor dokumen (ASUMSI A-113) ↔ kolom kategori. */
    public const TEMPLATE_FIELDS = [
        'invoiceNumberLocal' => 'invoice_number_local',
        'invoiceNumberExport' => 'invoice_number_export',
        'proformaNumberExport' => 'proforma_number_export',
    ];

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $merge = [];
        foreach (array_merge(array_keys(self::TEMPLATE_FIELDS), ['invoiceSignerName', 'invoiceSignerTitle']) as $field) {
            $value = $this->input($field);
            if (is_string($value)) {
                $merge[$field] = trim(preg_replace('/\s+/u', ' ', $value));
            }
        }
        $this->merge($merge);
    }

    public function rules(): array
    {
        $category = $this->route('category');
        $template = function (string $attribute, $value, $fail) {
            if ($error = DocumentNumberTemplate::error(is_string($value) ? $value : null)) {
                $fail(__('catalog.number_template.'.$error, ['attribute' => __('catalog.attributes.'.$attribute)]));
            }
        };
        $image = function (string $attribute, $value, $fail) {
            $media = Media::find($value);
            if ($media && ! $media->isImage()) {
                $fail(__('catalog.invoice_image_type', ['attribute' => __('catalog.attributes.'.$attribute)]));
            }
        };

        return array_merge([
            'slug' => ['nullable', 'string', 'max:120', Rule::unique('categories', 'slug')->ignore($category?->id)],
            'imageMediaId' => ['nullable', 'integer', 'exists:media,id'],
            'sortOrder' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'isActive' => ['nullable', 'boolean'],
            // Pola nomor invoice/proforma (ASUMSI A-113, menggantikan invoicePrefix A-102): wajib per kategori.
            'invoiceNumberLocal' => ['required', 'string', $template],
            'invoiceNumberExport' => ['required', 'string', $template],
            'proformaNumberExport' => ['required', 'string', 'different:invoiceNumberExport', $template],
            'invoiceStyle' => ['nullable', 'string', Rule::in(Category::INVOICE_STYLES)],
            'invoiceSignerName' => ['nullable', 'string', 'max:120'],
            'invoiceSignerTitle' => ['nullable', 'string', 'max:120'],
            'invoiceHeaderMediaId' => ['nullable', 'integer', 'exists:media,id', $image],
            'invoiceFooterMediaId' => ['nullable', 'integer', 'exists:media,id', $image],
            'invoiceShowFooter' => ['nullable', 'boolean'],
        ], I18n::rules('name', true, 160), I18n::rules('description', false, 2000));
    }

    public function withValidator(Validator $validator): void
    {
        // Proforma memesan nomor urut di bingkai invoice ekspor: bila bingkai itu direset tiap bulan, nomor proforma juga
        // harus memuat bulan, kalau tidak nomor proforma bulan berikutnya bisa sama dengan bulan sebelumnya.
        $validator->after(function (Validator $validator) {
            $export = (string) $this->input('invoiceNumberExport');
            $proforma = (string) $this->input('proformaNumberExport');
            if ($validator->errors()->hasAny(['invoiceNumberExport', 'proformaNumberExport'])) {
                return;
            }
            if (DocumentNumberTemplate::hasMonth($export) && ! DocumentNumberTemplate::hasMonth($proforma)) {
                $validator->errors()->add('proformaNumberExport', __('catalog.number_template.proforma_month', ['attribute' => __('catalog.attributes.proformaNumberExport')]));
            }
        });
    }
}
