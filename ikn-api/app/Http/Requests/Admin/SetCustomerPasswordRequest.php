<?php

namespace App\Http\Requests\Admin;

use App\Http\Requests\Account\AccountFormRequest;

// PUT /admin/customers/{customer}/password: { password, passwordConfirmation, requireChange? } (ASUMSI A-108).
// requireChange (bawaan true) = customer wajib mengganti kata sandi saat masuk berikutnya.
// Aturan sama dengan registrasi (PASSWORD_PATTERN, min 8, konfirmasi). Kedua field disembunyikan dari audit log (AuditLogger::HIDDEN).
class SetCustomerPasswordRequest extends AccountFormRequest
{
    public function rules(): array
    {
        return [
            'password' => $this->passwordRules(),
            'passwordConfirmation' => ['required', 'string'],
            'requireChange' => ['sometimes', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return $this->passwordMessages();
    }
}
