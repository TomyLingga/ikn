<?php

namespace App\Mail\Requests;

use App\Models\ContactMessage;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

// Ke penerima kategori pesan kontak (ASUMSI A-114, A-115): email kategori, atau admin yang boleh membuka kategori bila
// daftar emailnya kosong. $moved = pesan lama yang dipindahkan ke kategori ini. Bahasa admin: id. Balasan ke pengirim.
class ContactMessageAdmin extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public ContactMessage $contact;

    /** Akun admin penerima; null = alamat polos dari daftar email kategori (sapaan netral, bahasa id). */
    public ?User $admin;

    public bool $moved;

    public function __construct(ContactMessage $contact, ?User $admin = null, bool $moved = false)
    {
        $this->contact = $contact->withoutRelations();
        $this->admin = $admin;
        $this->moved = $moved;
        $this->locale = 'id';
    }

    public function build(): self
    {
        $url = rtrim((string) config('ikn.frontend_url'), '/').'/admin/contact-messages?open='.$this->contact->id;
        $category = $this->contact->category ? $this->contact->category->tr('name', $this->locale) : null;

        return $this->subject(__($this->moved ? 'requests.mail.contact.subject_moved' : 'requests.mail.contact.subject', ['name' => $this->contact->name, 'category' => $category ?: '-'], $this->locale))
            ->replyTo($this->contact->email, $this->contact->name)
            ->view('mail.requests.contact-admin', [
                'contact' => $this->contact,
                'admin' => $this->admin,
                'adminUrl' => $url,
                'locale' => $this->locale,
                'category' => $category,
                'moved' => $this->moved,
            ]);
    }
}
