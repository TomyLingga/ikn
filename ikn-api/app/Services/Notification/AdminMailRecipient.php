<?php

namespace App\Services\Notification;

use App\Models\User;

/** Satu penerima email admin: alamat, dan akun admin bila alamat itu milik akun (untuk sapaan dan bahasa). */
final class AdminMailRecipient
{
    public function __construct(public string $email, public ?User $user = null)
    {
    }

    /** Bentuk untuk Mail::to(): akun (nama + bahasa akun) atau alamat polos. */
    public function address(): User|string
    {
        return $this->user ?? $this->email;
    }
}
