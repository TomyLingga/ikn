<?php

namespace App\Http\Requests\Customer;

use App\Http\Requests\Account\AccountFormRequest;

// PUT /customer/password/required-change: { password, passwordConfirmation } (ASUMSI A-108).
// Tanpa currentPassword: rute hanya berlaku selama must_change_password aktif (CustomerPasswordService::completeRequiredChange).
class RequiredPasswordChangeRequest extends AccountFormRequest
{
    public function rules(): array
    {
        return [
            'password' => $this->passwordRules(),
            'passwordConfirmation' => ['required', 'string'],
        ];
    }

    public function messages(): array
    {
        return $this->passwordMessages();
    }
}
