<?php

namespace App\Http\Requests\Admin;

use App\Models\User;
use App\Support\EmailList;
use App\Support\I18n;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * POST/PUT /admin/contact-categories (ASUMSI A-114). `emails` dirapikan dulu (trim, huruf kecil, tanpa ganda) sehingga
 * alamat ganda tidak dihitung terhadap batas 10. `helpUrl` = path situs (diawali satu garis miring) atau http(s).
 */
class ContactCategoryRequest extends FormRequest
{
    public const HELP_URL_PATTERN = '~^(/(?!/)[^\s]*|https?://[^\s]+)$~i';

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('emails')) {
            $this->merge(['emails' => EmailList::tidy($this->input('emails'))]);
        }
    }

    public function attributes(): array
    {
        $attributes = __('contact.attributes');

        return is_array($attributes) ? $attributes : [];
    }

    public function messages(): array
    {
        return [
            'helpUrl.regex' => __('contact.help_url_invalid'),
            'adminIds.*.exists' => __('contact.admin_invalid'),
        ];
    }

    public function rules(): array
    {
        return array_merge(
            [
                'emails' => ['nullable', 'array', 'max:'.EmailList::MAX],
                // email:filter = aturan yang sama dengan penyaring saat mengirim (AdminMailRecipients), jadi alamat yang lolos pasti dikirimi.
                'emails.*' => ['string', 'email:filter', 'max:190'],
                'adminIds' => ['nullable', 'array', 'max:200'],
                'adminIds.*' => ['integer', 'distinct', Rule::exists('users', 'id')->whereIn('role', User::ADMIN_ROLES)],
                'isActive' => ['nullable', 'boolean'],
                'sortOrder' => ['nullable', 'integer', 'min:0', 'max:10000'],
                'helpUrl' => ['nullable', 'string', 'max:300', 'regex:'.self::HELP_URL_PATTERN],
            ],
            I18n::rules('name', true, 80),
            I18n::rules('helpText', false, 400),
            I18n::rules('helpLinkLabel', false, 80),
        );
    }
}
