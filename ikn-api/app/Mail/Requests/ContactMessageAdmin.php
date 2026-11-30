<?php

namespace App\Mail\Requests;

use App\Models\ContactMessage;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

// Ke admin bermodul messages saat pesan dari formulir kontak masuk. Bahasa admin: id. Balasan langsung ke pengirim.
class ContactMessageAdmin extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public ContactMessage $contact;

    public User $admin;

    public function __construct(ContactMessage $contact, User $admin)
    {
        $this->contact = $contact;
        $this->admin = $admin;
        $this->locale = 'id';
    }

    public function build(): self
    {
        $url = rtrim((string) config('ikn.frontend_url'), '/').'/admin/contact-messages?open='.$this->contact->id;

        return $this->subject(__('requests.mail.contact.subject', ['name' => $this->contact->name], $this->locale))
            ->replyTo($this->contact->email, $this->contact->name)
            ->view('mail.requests.contact-admin', ['contact' => $this->contact, 'admin' => $this->admin, 'adminUrl' => $url, 'locale' => $this->locale]);
    }
}
