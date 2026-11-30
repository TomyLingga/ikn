<?php

namespace App\Mail\Account;

use App\Models\User;
use Carbon\CarbonInterface;

// Dikirim setelah admin mengganti kata sandi customer (ASUMSI A-108). Tidak pernah memuat kata sandi.
class PasswordChangedByAdmin extends AccountMailable
{
    public string $url;

    public string $changedAt;

    // true = customer wajib membuat kata sandi sendiri saat masuk berikutnya (users.must_change_password).
    public bool $mustChange;

    public function __construct(User $user, CarbonInterface $changedAt, bool $mustChange = false)
    {
        parent::__construct($user);
        $this->mustChange = $mustChange;
        $this->url = $this->frontendUrl('/login');
        $at = $changedAt->copy()->setTimezone(config('app.timezone'))->locale($this->locale);
        $this->changedAt = $at->isoFormat('D MMMM YYYY, HH:mm').' '.$at->format('T');
    }

    public function build(): self
    {
        return $this->subject($this->trans('account.mail.password_changed.subject'))
            ->view('mail.account.password-changed-by-admin', [
                'user' => $this->user,
                'url' => $this->url,
                'changedAt' => $this->changedAt,
                'mustChange' => $this->mustChange,
            ]);
    }
}
