<?php

namespace App\Http\Requests\PublicSite;

use Illuminate\Foundation\Http\FormRequest;

// POST /requests/track: nomor permintaan (RFQ-/SMP-) + email PIC.
class TrackRequestRequest extends FormRequest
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
            'number' => ['required', 'string', 'max:20'],
            'email' => ['required', 'string', 'email', 'max:190'],
        ];
    }
}
