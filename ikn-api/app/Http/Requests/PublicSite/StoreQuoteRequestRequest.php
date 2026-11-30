<?php

namespace App\Http\Requests\PublicSite;

use App\Http\Requests\Concerns\RequesterRules;
use Illuminate\Foundation\Http\FormRequest;

// POST /quote-requests (tamu atau customer login): blok pemohon + produk + lampiran opsional (PDF/gambar).
class StoreQuoteRequestRequest extends FormRequest
{
    use RequesterRules;

    protected function prepareForValidation(): void
    {
        $this->prepareRequesterInput();
    }

    public function rules(): array
    {
        return array_merge($this->requesterRules(), [
            'attachment' => ['nullable', 'file'],
            'productSlug' => ['nullable', 'string', 'max:160'],
        ]);
    }
}
