<?php

namespace App\Services\Commerce;

use App\Mail\Requests\OfferResponseAdmin;
use App\Mail\Requests\OfferUpdate;
use App\Models\QuoteRequest;
use App\Models\RfqOffer;
use App\Models\User;
use App\Services\Notification\AdminMailRecipients;
use App\Services\Notification\InAppNotifier;
use App\Services\Requests\RequestNotifier;
use App\Support\Money;
use Illuminate\Mail\Mailable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Notifikasi penawaran harga RFQ (ASUMSI A-106). Pemohon: email (selalu, dengan tautan pelacakan bertoken) + lonceng
 * portal bila RFQ sudah tertaut ke akun, saat penawaran dikirim/direvisi/diperpanjang/harga balasan disetujui/kedaluwarsa.
 * Admin bermodul orders: lonceng saat customer menyetujui, menolak, membalas, atau penawaran kedaluwarsa. Email tanggapan
 * customer ke penerima jenis quote_requests (AdminMailRecipients, ASUMSI A-115).
 * Kegagalan kirim tidak menggagalkan aksi.
 */
class RfqOfferNotifier
{
    public const EVENT_SENT = 'sent';
    public const EVENT_REVISED = 'revised';
    public const EVENT_EXTENDED = 'extended';
    public const EVENT_COUNTER_ACCEPTED = 'counter_accepted';
    public const EVENT_EXPIRED = 'expired';

    public const EVENT_ACCEPTED = 'accepted';
    public const EVENT_REJECTED = 'rejected';
    public const EVENT_COUNTERED = 'countered';

    public function __construct(private InAppNotifier $inApp, private AdminMailRecipients $adminMail)
    {
    }

    public function offerSent(QuoteRequest $rfq, RfqOffer $offer, string $event): void
    {
        $this->toRequester($rfq, $offer, $event, [
            'total' => Money::format($offer->subtotalMinor(), $offer->currencyCode()),
            'until' => self::dateTime($offer->valid_until),
        ]);
    }

    public function offerExpired(QuoteRequest $rfq, RfqOffer $offer): void
    {
        $this->toRequester($rfq, $offer, self::EVENT_EXPIRED, []);
        $this->inApp->admins(
            RequestNotifier::MODULE,
            'admin.rfq_offer_expired',
            ['number' => $rfq->number, 'round' => (int) $offer->round, 'company' => $rfq->company_name],
            RequestNotifier::adminPath($rfq),
            ['requestNumber' => $rfq->number, 'offerId' => $offer->id]
        );
    }

    /** Customer menyetujui, menolak, atau membalas: lonceng admin bermodul orders + email penerima jenis quote_requests. */
    public function customerResponded(QuoteRequest $rfq, RfqOffer $offer, string $event): void
    {
        $this->inApp->admins(
            RequestNotifier::MODULE,
            'admin.rfq_offer_'.$event,
            [
                'number' => $rfq->number,
                'company' => $rfq->company_name,
                'total' => Money::format($offer->subtotalMinor(), $offer->currencyCode()),
                'reason' => $offer->response_note ?: '-',
            ],
            RequestNotifier::adminPath($rfq),
            ['requestNumber' => $rfq->number, 'offerId' => $offer->id]
        );

        $this->adminMail->deliver(
            $this->adminMail->forType(AdminMailRecipients::TYPE_QUOTE_REQUESTS),
            fn (?User $admin) => new OfferResponseAdmin($rfq, $offer, $event, $admin),
            'rfq offer'
        );
    }

    /** "28 Sep 2026 09:24 WIB" (zona aplikasi). */
    public static function dateTime(?Carbon $date): string
    {
        return $date ? $date->copy()->setTimezone(config('app.timezone'))->format('d M Y H:i').' WIB' : '-';
    }

    private function toRequester(QuoteRequest $rfq, RfqOffer $offer, string $event, array $params): void
    {
        if ($rfq->user_id) {
            $this->inApp->notify(
                (int) $rfq->user_id,
                'request.offer_'.$event,
                ['number' => $rfq->number] + $params,
                '/dashboard/permintaan/'.$rfq->number,
                ['requestNumber' => $rfq->number, 'offerId' => $offer->id]
            );
        }

        // A list of recipients: a bare ['email' => .., 'name' => ..] is read as two addresses (the name becomes an address).
        $this->send([['email' => $rfq->pic_email, 'name' => $rfq->pic_name]], new OfferUpdate($rfq, $offer, $event));
    }

    /** @param  mixed  $recipients */
    private function send($recipients, Mailable $mail): void
    {
        try {
            Mail::to($recipients)->send($mail);
        } catch (Throwable $e) {
            Log::warning('rfq offer notification failed: '.$e->getMessage(), ['mail' => get_class($mail)]);
        }
    }
}
