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
use App\Services\Auth\ModuleAccess;
use App\Services\Notification\InAppNotifier;
use Illuminate\Mail\Mailable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Notifikasi permintaan RFQ/sampel dan pesan kontak (ASUMSI A-100). Admin: lonceng (InAppNotifier::admins) + email
 * ke admin aktif bermodul terkait. Pemohon: email konfirmasi dan email setiap perubahan status, selalu dengan tautan
 * pelacakan bertoken; customer login juga mendapat notifikasi lonceng portal. Kegagalan kirim tidak menggagalkan aksi.
 */
class RequestNotifier
{
    /** Modul admin yang menangani permintaan RFQ dan sampel. */
    public const MODULE = 'orders';

    public const CONTACT_MODULE = 'messages';

    public function __construct(private ModuleAccess $access, private InAppNotifier $inApp)
    {
    }

    /** @param  QuoteRequest|SampleRequest  $request */
    public function submitted($request): void
    {
        $kind = $request->kind();
        $this->inApp->admins(
            self::MODULE,
            'admin.'.($kind === QuoteRequest::KIND ? 'quote_request_new' : 'sample_request_new'),
            ['number' => $request->number, 'company' => $request->company_name],
            self::adminPath($request),
            ['requestNumber' => $request->number, 'kind' => $kind]
        );

        foreach ($this->access->adminsWith(self::MODULE) as $admin) {
            $this->send($admin, new RequestSubmittedAdmin($request, $admin));
        }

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

    public function contactReceived(ContactMessage $message): void
    {
        $this->inApp->admins(
            self::CONTACT_MODULE,
            'admin.contact_message_new',
            ['name' => $message->name, 'subject' => $message->subject ?: '-'],
            '/admin/contact-messages?open='.$message->id,
            ['contactMessageId' => $message->id]
        );

        foreach ($this->access->adminsWith(self::CONTACT_MODULE) as $admin) {
            $this->send($admin, new ContactMessageAdmin($message, $admin));
        }
    }

    /** @param  QuoteRequest|SampleRequest  $request */
    public static function adminPath($request): string
    {
        return ($request->kind() === QuoteRequest::KIND ? '/admin/quote-requests/' : '/admin/sample-requests/').$request->number;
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
