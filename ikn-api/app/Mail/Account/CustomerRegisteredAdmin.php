<?php

namespace App\Mail\Account;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

// Ke penerima jenis `customers` (ASUMSI A-115) saat customer baru mendaftar dan menunggu persetujuan. Bahasa admin: id.
class CustomerRegisteredAdmin extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public User $customer;

    /** Akun admin penerima; null = alamat polos dari pengaturan penerima (sapaan netral, bahasa id). */
    public ?User $admin;

    public function __construct(User $customer, ?User $admin = null)
    {
        $this->customer = $customer->withoutRelations();
        $this->admin = $admin;
        $this->locale = 'id';
    }

    public function build(): self
    {
        $this->customer->loadMissing('profile');

        return $this->subject(__('account.mail.registered_admin.subject', ['name' => $this->customer->name], $this->locale))
            ->view('mail.account.customer-registered-admin', [
                'customer' => $this->customer,
                'profile' => $this->customer->profile,
                'admin' => $this->admin,
                'adminUrl' => rtrim((string) config('ikn.frontend_url'), '/').'/admin/customers',
                'locale' => $this->locale,
            ]);
    }
}
