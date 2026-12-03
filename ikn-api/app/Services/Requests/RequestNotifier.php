<?php

namespace App\Services\Requests;

use App\Mail\Requests\ContactMessageAdmin;
use App\Mail\Requests\RequestReceived;
use App\Mail\Requests\RequestStatusChanged;
use App\Mail\Requests\RequestSubmittedAdmin;
use App\Models\ContactMessage;
use App\Models\QuoteRequest;
use App\Models\RequestStatusHistory;
use App\Models\SampleRequest;
use App\Models\User;
use App\Models\UserNotification;
use App\Services\Contact\ContactAccess;
use App\Services\Notification\AdminMailRecipients;
use App\Services\Notification\InAppNotifier;
use Illuminate\Mail\Mailable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Notifikasi permintaan RFQ/sampel dan pesan kontak (ASUMSI A-100). Admin: lonceng (InAppNotifier) ke akun bermodul
 * terkait + email ke penerima yang ditentukan AdminMailRecipients (jenis quote_requests/sample_requests, atau email
 * kategori pesan kontak; ASUMSI A-114, A-115). Pemohon: email konfirmasi dan email setiap perubahan status, selalu
 * dengan tautan pelacakan bertoken; customer login juga mendapat notifikasi lonceng portal. Kegagalan kirim tidak
 * menggagalkan aksi.
 */
class RequestNotifier
{
    /** Modul admin yang menangani permintaan RFQ dan sampel. */
    public const MODULE = 'orders';

    public const CONTACT_MODULE = ContactAccess::MODULE;

    public function __construct(private InAppNotifier $inApp, private AdminMailRecipients $adminMail, private ContactAccess $contacts)
    {
    }

    /** @param  QuoteRequest|SampleRequest  $request */
    public function submitted($request): void
    {
        $kind = $request->kind();
        $isQuote = $kind === QuoteRequest::KIND;
        $this->inApp->admins(
            self::MODULE,
            'admin.'.($isQuote ? 'quote_request_new' : 'sample_request_new'),
            ['number' => $request->number, 'company' => $request->company_name],
            self::adminPath($request),
            ['requestNumber' => $request->number, 'kind' => $kind]
        );

        $this->adminMail->deliver(
            $this->adminMail->forType($isQuote ? AdminMailRecipients::TYPE_QUOTE_REQUESTS : AdminMailRecipients::TYPE_SAMPLE_REQUESTS),
            fn (?User $admin) => new RequestSubmittedAdmin($request, $admin),
            'request'
        );

        // A list of recipients: a bare ['email' => .., 'name' => ..] is read as two addresses (the name becomes an address).
        $this->send([['email' => $request->pic_email, 'name' => $request->pic_name]], new RequestReceived($request));
    }

    /** @param  QuoteRequest|SampleRequest  $request */
    public function statusChanged($request, RequestStatusHistory $history): void
    {
        if ($request->user_id) {
            $this->inApp->notify(
                (int) $request->user_id,
                'request.status_changed',
                [
                    'number' => $request->number,
                    'status' => [
                        'id' => __('requests.status.'.$request->kind().'.'.$request->status, [], 'id'),
                        'en' => __('requests.status.'.$request->kind().'.'.$request->status, [], 'en'),
                    ],
                ],
                '/dashboard/permintaan/'.$request->number,
                ['requestNumber' => $request->number, 'kind' => $request->kind()]
            );
        }

        $this->send([['email' => $request->pic_email, 'name' => $request->pic_name]], new RequestStatusChanged($request, $history));
    }

    /** Pesan kontak baru: lonceng ke admin yang boleh membuka kategorinya, email ke penerima kategori. */
    public function contactReceived(ContactMessage $message): void
    {
        $this->notifyContact($message, false, null);
    }

    /** Pesan dipindahkan ke kategori lain: tim kategori baru diberi tahu (lonceng + email), pelaku dilewati di lonceng. */
    public function contactMoved(ContactMessage $message, ?User $actor = null): void
    {
        $this->notifyContact($message, true, $actor);
    }

    /** @param  QuoteRequest|SampleRequest  $request */
    public static function adminPath($request): string
    {
        return ($request->kind() === QuoteRequest::KIND ? '/admin/quote-requests/' : '/admin/sample-requests/').$request->number;
    }

    private function notifyContact(ContactMessage $message, bool $moved, ?User $actor): void
    {
        $category = $message->category()->with('admins')->first();
        $url = '/admin/contact-messages?open='.$message->id;
        $data = ['contactMessageId' => $message->id, 'categoryId' => $category?->id];

        try {
            // Tanpa kategori (tidak dibuat lagi) = semua admin modul messages.
            $admins = $category ? $this->contacts->adminsFor($category) : null;
            if ($moved && $admins !== null) {
                // Lonceng lama memuat nama dan subjek: hapus untuk akun yang tidak boleh membuka kategori barunya.
                UserNotification::whereIn('type', ['admin.contact_message_new', 'admin.contact_message_moved'])
                    ->where('data->contactMessageId', (string) $message->id)
                    ->whereNotIn('user_id', $admins->pluck('id')->all())
                    ->delete();
            }
            if ($admins === null) {
                $this->inApp->admins(self::CONTACT_MODULE, 'admin.contact_message_new', ['name' => $message->name, 'subject' => $message->subject ?: '-'], $url, $data);
            } elseif ($moved) {
                $this->inApp->users($admins, 'admin.contact_message_moved', ['name' => $message->name, 'category' => $category->name], $url, $data, $actor?->id);
            } else {
                $this->inApp->users($admins, 'admin.contact_message_new', ['name' => $message->name, 'subject' => $message->subject ?: '-'], $url, $data);
            }
        } catch (Throwable $e) {
            Log::warning('contact in-app notification failed: '.$e->getMessage(), ['message' => $message->id]);
        }

        // Pelaku pemindahan tidak dikirimi email atas aksinya sendiri (alamat tim di daftar email kategori tetap dikirimi).
        $recipients = array_values(array_filter(
            $this->adminMail->forContactCategory($category),
            fn ($recipient) => ! ($actor && $recipient->user && (int) $recipient->user->id === (int) $actor->id)
        ));
        $this->adminMail->deliver($recipients, fn (?User $admin) => new ContactMessageAdmin($message, $admin, $moved), 'contact');
    }

    /** @param  mixed  $recipients */
    private function send($recipients, Mailable $mail): void
    {
        try {
            Mail::to($recipients)->send($mail);
        } catch (Throwable $e) {
            Log::warning('request notification failed: '.$e->getMessage(), ['mail' => get_class($mail)]);
        }
    }
}
