<?php

namespace App\Http\Requests\Chat;

use App\Models\ChatMessage;
use Illuminate\Foundation\Http\FormRequest;

// Permintaan tamu yang membawa token percakapan: GET /chat/guest?token, POST /chat/guest/messages,
// PUT /chat/guest/messages/{message}, POST /chat/guest/messages/{message}/retract, POST /chat/guest/read,
// GET /chat/guest/files/{media} (lampiran, ASUMSI A-104). POST .../messages boleh membawa `file` (multipart).
class GuestChatRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('body'))) {
            $this->merge(['body' => trim($this->input('body'))]);
        }
    }

    public function rules(): array
    {
        // Isi wajib saat mengedit (PUT); saat mengirim pesan baru (POST .../messages) wajib bila tanpa lampiran.
        $sending = $this->isMethod('POST') && $this->is('*/messages');
        $needsBody = $this->isMethod('PUT') ? 'required' : ($sending ? 'required_without:file' : 'nullable');

        return [
            'token' => ['required', 'string', 'max:64'],
            'after' => ['nullable', 'integer', 'min:0'],
            'before' => ['nullable', 'integer', 'min:1'],
            'rev' => ['nullable', 'integer', 'min:0'],
            'body' => [$needsBody, 'nullable', 'string', 'max:'.ChatMessage::BODY_MAX],
            'file' => ['nullable', 'file'],
        ];
    }

    public function token(): string
    {
        return (string) $this->validated()['token'];
    }
}
