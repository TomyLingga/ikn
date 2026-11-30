<?php

namespace App\Console\Commands;

use App\Services\Commerce\RfqOfferService;
use Illuminate\Console\Command;

// Tiap 15 menit (ASUMSI A-106): penawaran harga RFQ yang masih menunggu jawaban atau sudah disetujui tetapi belum
// di-checkout sampai valid_until menjadi expired, RFQ kembali ke in_progress, pemohon + admin diberi tahu. Idempoten.
class RfqOffersExpire extends Command
{
    protected $signature = 'rfq:offers-expire';

    protected $description = 'Expire RFQ price offers that passed their validity without an answer or checkout';

    public function handle(RfqOfferService $offers): int
    {
        $count = $offers->expireOffers(now());
        $this->info(sprintf('%d offer(s) expired.', $count));

        return self::SUCCESS;
    }
}
