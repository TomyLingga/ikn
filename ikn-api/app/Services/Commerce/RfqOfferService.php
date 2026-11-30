<?php

namespace App\Services\Commerce;

use App\Exceptions\ApiException;
use App\Models\Order;
use App\Models\Product;
use App\Models\QuoteRequest;
use App\Models\RfqOffer;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Requests\RequestNotifier;
use App\Services\Requests\RequestWorkflow;
use App\Support\Money;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Satu pintu penawaran harga dari RFQ (ASUMSI A-106), pola penawaran ongkir CIF (A-89). Setiap aksi berjalan dalam
 * transaksi dengan urutan kunci tetap: baris RFQ lalu baris penawaran (checkout memakai urutan yang sama lewat
 * lockForCheckout), sehingga dua aksi bersamaan terurut dan hanya satu yang berhasil.
 *
 * Alur: admin menawar (proposed) → customer menerima (accepted), menolak (rejected), atau membalas per baris (putaran
 * admin = countered, putaran customer = proposed) → admin menerima balasan (accepted) atau menawar lagi (superseded).
 * Putaran accepted di-checkout lewat CheckoutService dengan harga terkunci sampai valid_until, lalu menjadi ordered.
 * Status RFQ ikut: quoted (menunggu customer), in_progress (giliran admin), accepted, ordered; perubahan status RFQ
 * lewat RequestWorkflow tanpa email generik (email penawaran dikirim RfqOfferNotifier).
 */
class RfqOfferService
{
    public function __construct(
        private CommerceSettings $settings,
        private RequestWorkflow $workflow,
        private RfqOfferNotifier $notifier,
        private AuditLogger $audit,
        private FactoryOrderRule $factoryRule,
    ) {
    }

    // ---- Admin ----

    /**
     * Admin mengirim penawaran baru (pertama, revisi, atau jawaban atas harga balasan). Putaran terbuka sebelumnya
     * (proposed/accepted yang belum dipesan) menjadi superseded.
     *
     * @param  array<int, array{productId:int, qty:int, unitPrice:int, note?:string|null}>  $lines  unitPrice = satuan terkecil
     *
     * @throws ApiException 409 OFFER_NOT_ALLOWED (RFQ ditutup/dibatalkan) | 422 MIXED_CATEGORIES
     * @throws ValidationException 422 (produk, mata uang, masa berlaku)
     */
    public function adminPropose(QuoteRequest $rfq, User $admin, array $lines, ?string $currency = null, ?Carbon $validUntil = null, ?string $note = null): RfqOffer
    {
        $currency = $this->offerCurrency($rfq, $currency);
        $built = $this->buildLines($lines, $rfq->preferredLocale());

        [$offer, $revised] = DB::transaction(function () use ($rfq, $admin, $built, $currency, $validUntil, $note) {
            $locked = $this->lockRfq($rfq);
            if (! $locked->acceptsOffers()) {
                throw ApiException::conflict('OFFER_NOT_ALLOWED', __('offers.rfq_closed', ['number' => $locked->number]), ['status' => $locked->status]);
            }
            $now = now();
            $validUntil = $this->validUntil($validUntil, $now);

            $open = RfqOffer::where('quote_request_id', $locked->id)->whereIn('status', RfqOffer::OPEN_STATUSES)->lockForUpdate()->get();
            foreach ($open as $previous) {
                $previous->forceFill(['status' => RfqOffer::STATUS_SUPERSEDED, 'responded_at' => $now, 'responded_by' => $admin->id])->save();
            }
            $revised = RfqOffer::where('quote_request_id', $locked->id)->exists();

            $offer = RfqOffer::create([
                'quote_request_id' => $locked->id,
                'round' => (int) RfqOffer::where('quote_request_id', $locked->id)->max('round') + 1,
                'proposed_by' => RfqOffer::BY_ADMIN,
                'currency' => $currency,
                'category_id' => $built['categoryId'],
                'subtotal' => Money::fromMinor(0, $currency),
                'note' => $this->cleanNote($note),
                'valid_until' => $validUntil,
                'status' => RfqOffer::STATUS_PROPOSED,
                'created_by' => $admin->id,
            ]);
            $this->writeLines($offer, $built['lines']);

            $this->syncRfq($locked, QuoteRequest::STATUS_QUOTED, $admin, $revised ? 'revised' : 'sent', $offer);

            return [$offer, $revised];
        });

        $this->notifier->offerSent($rfq->refresh(), $offer, $revised ? RfqOfferNotifier::EVENT_REVISED : RfqOfferNotifier::EVENT_SENT);

        return $offer;
    }

    /**
     * Admin memperpanjang putaran terakhir yang masih proposed/accepted, atau menghidupkan kembali yang expired
     * (kembali ke accepted bila sebelumnya sudah disetujui, selain itu proposed).
     *
     * @throws ApiException 404 | 409 OFFER_STALE | OFFER_NOT_ALLOWED
     */
    public function adminExtend(QuoteRequest $rfq, RfqOffer $offer, Carbon $validUntil, User $admin): RfqOffer
    {
        $offer = DB::transaction(function () use ($rfq, $offer, $validUntil, $admin) {
            $locked = $this->lockRfq($rfq);
            $fresh = $this->lockOffer($locked, $offer);
            if (! $locked->acceptsOffers()) {
                throw ApiException::conflict('OFFER_NOT_ALLOWED', __('offers.rfq_closed', ['number' => $locked->number]), ['status' => $locked->status]);
            }
            $extendable = in_array($fresh->status, [RfqOffer::STATUS_PROPOSED, RfqOffer::STATUS_ACCEPTED, RfqOffer::STATUS_EXPIRED], true)
                && ($fresh->isByAdmin() || $fresh->accepted_at !== null);
            if (! $extendable || ! $this->isLatest($locked, $fresh)) {
                throw $this->stale($fresh);
            }
            $now = now();
            $status = $fresh->status === RfqOffer::STATUS_EXPIRED
                ? ($fresh->accepted_at !== null ? RfqOffer::STATUS_ACCEPTED : RfqOffer::STATUS_PROPOSED)
                : $fresh->status;
            $fresh->forceFill(['valid_until' => $this->validUntil($validUntil, $now, true), 'status' => $status])->save();

            $this->syncRfq($locked, $status === RfqOffer::STATUS_ACCEPTED ? QuoteRequest::STATUS_ACCEPTED : QuoteRequest::STATUS_QUOTED, $admin, 'extended', $fresh, [
                'until' => RfqOfferNotifier::dateTime($fresh->valid_until),
            ]);

            return $fresh;
        });

        $this->notifier->offerSent($rfq->refresh(), $offer, RfqOfferNotifier::EVENT_EXTENDED);

        return $offer;
    }

    /**
     * Admin menyetujui harga balasan customer: putaran customer menjadi accepted dan berlaku untuk checkout sampai
     * $validUntil (kosong = setting rfq_offer_valid_days).
     *
     * @throws ApiException 409 OFFER_STALE | OFFER_NOT_ALLOWED
     */
    public function adminAcceptCounter(QuoteRequest $rfq, RfqOffer $offer, User $admin, ?Carbon $validUntil = null): RfqOffer
    {
        $offer = DB::transaction(function () use ($rfq, $offer, $admin, $validUntil) {
            $locked = $this->lockRfq($rfq);
            $fresh = $this->lockOffer($locked, $offer);
            if (! $fresh->isProposed() || ! $this->isLatest($locked, $fresh)) {
                throw $this->stale($fresh);
            }
            if ($fresh->isByAdmin()) {
                throw ApiException::conflict('OFFER_NOT_ALLOWED', __('offers.not_allowed'), ['offerId' => $fresh->id, 'proposedBy' => $fresh->proposed_by]);
            }
            $now = now();
            $fresh->forceFill([
                'status' => RfqOffer::STATUS_ACCEPTED,
                'accepted_at' => $now,
                'responded_at' => $now,
                'responded_by' => $admin->id,
                'valid_until' => $this->validUntil($validUntil, $now),
            ])->save();

            $this->syncRfq($locked, QuoteRequest::STATUS_ACCEPTED, $admin, 'counter_accepted', $fresh);

            return $fresh;
        });

        $this->notifier->offerSent($rfq->refresh(), $offer, RfqOfferNotifier::EVENT_COUNTER_ACCEPTED);

        return $offer;
    }

    /**
     * RFQ ditutup/dibatalkan admin: putaran yang masih berjalan ikut ditutup (superseded). Dipanggil setelah status RFQ
     * berubah lewat PUT /admin/quote-requests/{n}/status.
     */
    public function closeOpenOffers(QuoteRequest $rfq, ?User $admin): int
    {
        return DB::transaction(function () use ($rfq, $admin) {
            $this->lockRfq($rfq);

            return RfqOffer::where('quote_request_id', $rfq->id)->whereIn('status', RfqOffer::OPEN_STATUSES)->update([
                'status' => RfqOffer::STATUS_SUPERSEDED,
                'responded_at' => $this->dbTime(now()),
                'responded_by' => $admin?->id,
                'updated_at' => $this->dbTime(now()),
            ]);
        });
    }

    // ---- Customer ----

    /**
     * RFQ untuk aksi customer: milik akun ini, atau milik tamu dengan email PIC yang sama (ditautkan saat aksi).
     * RFQ akun lain atau email lain = 404, agar nomor RFQ orang lain tidak bisa ditebak.
     *
     * @throws ApiException 404
     */
    public function customerRfq(User $user, string $number): QuoteRequest
    {
        $rfq = QuoteRequest::where('number', strtoupper(trim($number)))->first();
        $owned = $rfq && (int) $rfq->user_id === (int) $user->id;
        $claimable = $rfq && $rfq->user_id === null && $rfq->matchesEmail($user);
        if (! $owned && ! $claimable) {
            throw ApiException::notFound(__('requests.not_found'));
        }

        return $rfq;
    }

    /** @throws ApiException 409 OFFER_STALE | OFFER_EXPIRED | OFFER_NOT_ALLOWED | OFFER_CURRENCY_MISMATCH; 403 OFFER_EMAIL_MISMATCH */
    public function customerAccept(QuoteRequest $rfq, RfqOffer $offer, User $user): RfqOffer
    {
        $result = DB::transaction(function () use ($rfq, $offer, $user) {
            $locked = $this->lockRfq($rfq);
            $fresh = $this->lockOffer($locked, $offer);
            $this->assertCustomer($locked, $user, $fresh);
            if ($this->isOverdue($fresh)) {
                return ['expired' => $fresh];
            }
            $this->assertAnswerable($locked, $fresh);
            $now = now();
            $fresh->forceFill([
                'status' => RfqOffer::STATUS_ACCEPTED,
                'accepted_at' => $now,
                'responded_at' => $now,
                'responded_by' => $user->id,
            ])->save();
            $this->syncRfq($locked, QuoteRequest::STATUS_ACCEPTED, $user, 'accepted', $fresh);

            return ['offer' => $fresh];
        });
        $offer = $this->afterCustomerAction($rfq, $result);
        $this->notifier->customerResponded($rfq->refresh(), $offer, RfqOfferNotifier::EVENT_ACCEPTED);

        return $offer;
    }

    /** @throws ApiException sama dengan customerAccept */
    public function customerReject(QuoteRequest $rfq, RfqOffer $offer, User $user, string $reason): RfqOffer
    {
        $result = DB::transaction(function () use ($rfq, $offer, $user, $reason) {
            $locked = $this->lockRfq($rfq);
            $fresh = $this->lockOffer($locked, $offer);
            $this->assertCustomer($locked, $user, $fresh, false);
            if ($this->isOverdue($fresh)) {
                return ['expired' => $fresh];
            }
            $this->assertAnswerable($locked, $fresh);
            $fresh->forceFill([
                'status' => RfqOffer::STATUS_REJECTED,
                'response_note' => $this->cleanNote($reason),
                'responded_at' => now(),
                'responded_by' => $user->id,
            ])->save();
            $this->syncRfq($locked, QuoteRequest::STATUS_IN_PROGRESS, $user, 'rejected', $fresh, [], $fresh->response_note);

            return ['offer' => $fresh];
        });
        $offer = $this->afterCustomerAction($rfq, $result);
        $this->notifier->customerResponded($rfq->refresh(), $offer, RfqOfferNotifier::EVENT_REJECTED);

        return $offer;
    }

    /**
     * Customer membalas dengan harga satuan per baris (produk dan jumlah tetap). Baris yang tidak dikirim memakai harga
     * penawaran admin; paling tidak satu harga harus berubah.
     *
     * @param  array<int, array{lineId:int, unitPrice:int}>  $prices
     *
     * @throws ApiException sama dengan customerAccept
     * @throws ValidationException 422 baris tidak dikenal / tidak ada perubahan
     */
    public function customerCounter(QuoteRequest $rfq, RfqOffer $offer, User $user, array $prices, ?string $note = null): RfqOffer
    {
        $result = DB::transaction(function () use ($rfq, $offer, $user, $prices, $note) {
            $locked = $this->lockRfq($rfq);
            $fresh = $this->lockOffer($locked, $offer);
            $this->assertCustomer($locked, $user, $fresh);
            if ($this->isOverdue($fresh)) {
                return ['expired' => $fresh];
            }
            $this->assertAnswerable($locked, $fresh);

            $byLine = [];
            foreach (array_values($prices) as $i => $row) {
                $lineId = (int) ($row['lineId'] ?? 0);
                if (! $fresh->offerLines()->contains('id', $lineId)) {
                    throw ValidationException::withMessages(["lines.$i.lineId" => [__('offers.counter_line_invalid')]]);
                }
                $byLine[$lineId] = max(1, (int) ($row['unitPrice'] ?? 0));
            }
            $changed = false;
            $lines = [];
            foreach ($fresh->offerLines() as $line) {
                $price = $byLine[$line->id] ?? $line->unitPriceMinor();
                $changed = $changed || $price !== $line->unitPriceMinor();
                $lines[] = [
                    'productId' => $line->product_id,
                    'snapshot' => $line->product_snapshot,
                    'qty' => (int) $line->qty,
                    'unitPrice' => $price,
                    'note' => $line->note,
                ];
            }
            if (! $changed) {
                throw ValidationException::withMessages(['lines' => [__('offers.counter_unchanged')]]);
            }

            $now = now();
            $fresh->forceFill(['status' => RfqOffer::STATUS_COUNTERED, 'responded_at' => $now, 'responded_by' => $user->id])->save();
            $counter = RfqOffer::create([
                'quote_request_id' => $locked->id,
                'round' => $fresh->round + 1,
                'proposed_by' => RfqOffer::BY_CUSTOMER,
                'currency' => $fresh->currencyCode(),
                'category_id' => $fresh->category_id,
                'subtotal' => Money::fromMinor(0, $fresh->currencyCode()),
                'note' => $this->cleanNote($note),
                'valid_until' => null,
                'status' => RfqOffer::STATUS_PROPOSED,
                'created_by' => $user->id,
            ]);
            $this->writeLines($counter, $lines);
            $this->syncRfq($locked, QuoteRequest::STATUS_IN_PROGRESS, $user, 'countered', $counter, [], $counter->note);

            return ['offer' => $counter];
        });
        $offer = $this->afterCustomerAction($rfq, $result);
        $this->notifier->customerResponded($rfq->refresh(), $offer, RfqOfferNotifier::EVENT_COUNTERED);

        return $offer;
    }

    // ---- Checkout (dipanggil CheckoutService / CartQuoteController) ----

    /**
     * Putaran accepted yang boleh di-checkout user ini, tanpa mengunci (pratinjau /cart/quote).
     *
     * @throws ApiException 404 | 403 OFFER_EMAIL_MISMATCH | 409 OFFER_NOT_ALLOWED | OFFER_EXPIRED | OFFER_CURRENCY_MISMATCH
     */
    public function forCheckout(User $user, int $offerId): RfqOffer
    {
        $offer = RfqOffer::with(['lines', 'quoteRequest'])->find($offerId);
        if (! $offer || ! $offer->quoteRequest) {
            throw ApiException::notFound(__('requests.not_found'));
        }
        $this->assertCheckoutable($offer->quoteRequest, $offer, $user);

        return $offer;
    }

    /**
     * Sama dengan forCheckout, tetapi mengunci baris RFQ lalu penawaran (FOR UPDATE) di dalam transaksi checkout,
     * sehingga dua checkout bersamaan untuk penawaran yang sama terurut dan yang kedua melihat status ordered.
     */
    public function lockForCheckout(User $user, int $offerId): RfqOffer
    {
        $offer = RfqOffer::with('quoteRequest')->find($offerId);
        // Kepemilikan dicek sebelum mengunci: penawaran akun lain = 404 tanpa FOR UPDATE pada RFQ orang lain.
        if (! $offer || ! $offer->quoteRequest || ! $this->ownsForCheckout($offer->quoteRequest, $user)) {
            throw ApiException::notFound(__('requests.not_found'));
        }
        $rfq = $this->lockRfq($offer->quoteRequest);
        $fresh = $this->lockOffer($rfq, $offer);
        $fresh->setRelation('quoteRequest', $rfq);
        $this->assertCheckoutable($rfq, $fresh, $user);

        return $fresh;
    }

    /** Di dalam transaksi checkout setelah order dibuat: putaran → ordered, RFQ → ordered (riwayat tanpa email generik). */
    public function markOrdered(RfqOffer $offer, Order $order, User $user): void
    {
        $now = now();
        $offer->forceFill(['status' => RfqOffer::STATUS_ORDERED, 'ordered_at' => $now, 'responded_at' => $offer->responded_at ?? $now])->save();
        $rfq = $offer->quoteRequest ?? QuoteRequest::findOrFail($offer->quote_request_id);
        $this->syncRfq($rfq, QuoteRequest::STATUS_ORDERED, $user, 'ordered', $offer, ['order' => $order->number], null, ['orderNumber' => $order->number]);
    }

    // ---- Scheduler (rfq:offers-expire) ----

    /**
     * Putaran admin proposed dan putaran accepted yang belum dipesan, lewat valid_until → expired; RFQ kembali ke
     * in_progress (giliran admin). Customer diberi tahu (lonceng + email), admin lewat lonceng. Idempoten.
     */
    public function expireOffers(?Carbon $now = null): int
    {
        $now = $now ?? now();
        $count = 0;
        $query = RfqOffer::whereIn('status', RfqOffer::OPEN_STATUSES)
            ->whereNotNull('valid_until')->where('valid_until', '<', $now)->orderBy('id');

        foreach ($query->cursor() as $offer) {
            $marked = $this->markExpiredNow($offer, $now);
            if ($marked) {
                $this->notifier->offerExpired($marked->quoteRequest, $marked);
                $count++;
            }
        }

        return $count;
    }

    // ---- Tampilan ----

    /**
     * Hak viewer menjawab penawaran (dipakai RequestDetailResource): reason login_required | email_mismatch |
     * not_active | not_verified | currency_mismatch | null. currency_mismatch hanya bila ada putaran terbuka.
     */
    public function accessFor(QuoteRequest $rfq, ?User $viewer, ?RfqOffer $open = null): array
    {
        $reason = null;
        if (! $viewer || ! $viewer->isCustomer()) {
            $reason = 'login_required';
        } elseif (! $rfq->matchesEmail($viewer) || ($rfq->user_id !== null && (int) $rfq->user_id !== (int) $viewer->id)) {
            $reason = 'email_mismatch';
        } elseif (! $viewer->isActive()) {
            $reason = 'not_active';
        } elseif ($rfq->user_id === null && ! $viewer->hasVerifiedEmail()) {
            $reason = 'not_verified';
        } elseif ($open && $open->currencyCode() !== $viewer->currency()) {
            $reason = 'currency_mismatch';
        }

        return [
            'canRespond' => $reason === null,
            'reason' => $reason,
            'email' => $rfq->pic_email,
            'accountCurrency' => $viewer && $viewer->isCustomer() ? $viewer->currency() : null,
        ];
    }

    /**
     * Isian awal form penawaran admin: mata uang (terkunci bila RFQ terhubung ke akun customer), masa berlaku, dan baris
     * dari item RFQ (qty dibulatkan ke atas, harga katalog dalam mata uang itu bila ada).
     */
    public function adminDefaults(QuoteRequest $rfq): array
    {
        $customer = $this->linkedCustomer($rfq);
        $currency = $customer ? $customer->currency() : null;
        $rfq->loadMissing('items.product.category');

        return [
            'currency' => $currency,
            'currencyLocked' => $customer !== null,
            // Setting commerce allow_multi_factory_orders: mati = form admin memperingatkan baris lintas pabrik (422 MIXED_FACTORIES).
            'allowMultiFactoryOrders' => $this->factoryRule->allowsMultipleFactories(),
            'customer' => $customer ? [
                'id' => $customer->id,
                'name' => $customer->name,
                'email' => $customer->email,
                'status' => $customer->status,
                'market' => $customer->market(),
            ] : null,
            'validDays' => (int) $this->settings->get('rfq_offer_valid_days'),
            'maxDays' => (int) $this->settings->get('rfq_offer_max_days'),
            'lines' => $rfq->items->filter(fn ($item) => $item->product && ! $item->product->trashed())->map(function ($item) use ($currency) {
                $product = $item->product;

                return [
                    'productId' => $product->id,
                    'productSlug' => $product->slug,
                    'productCode' => $product->code,
                    'productName' => $product->name,
                    'unit' => $product->unit,
                    'categoryId' => $product->category_id,
                    'categoryName' => $product->category?->name,
                    'qty' => max(1, (int) ceil($item->quantityValue())),
                    'unitPrice' => $currency ? $product->effectivePriceMinor($currency) : null,
                    'note' => $item->spec_note,
                ];
            })->values()->all(),
        ];
    }

    // ---- helper ----

    /** Akun customer RFQ: pemilik (user_id) atau customer dengan email PIC yang sama (belum ditautkan). */
    public function linkedCustomer(QuoteRequest $rfq): ?User
    {
        if ($rfq->user_id) {
            $user = $rfq->relationLoaded('user') ? $rfq->user : User::find($rfq->user_id);
            if ($user && $user->isCustomer()) {
                return $user;
            }
        }

        return User::customers()->where('email', $rfq->pic_email)->first();
    }

    /** @throws ValidationException 422 currency */
    private function offerCurrency(QuoteRequest $rfq, ?string $input): string
    {
        $input = $input !== null && trim($input) !== '' ? strtoupper(trim($input)) : null;
        $customer = $this->linkedCustomer($rfq);
        if ($customer) {
            $currency = $customer->currency();
            if ($input !== null && $input !== $currency) {
                throw ValidationException::withMessages(['currency' => [__('offers.currency_locked', ['currency' => $currency])]]);
            }

            return $currency;
        }
        if ($input === null || ! in_array($input, [Money::CURRENCY_IDR, Money::CURRENCY_USD], true)) {
            throw ValidationException::withMessages(['currency' => [__('offers.currency_required')]]);
        }

        return $input;
    }

    /**
     * Produk ada (tidak dihapus), tidak dobel, dan satu kategori (keputusan pemilik: satu kategori per order).
     *
     * @return array{categoryId:int, lines: array<int, array{productId:int, snapshot:array, qty:int, unitPrice:int, note:?string}>}
     *
     * @throws ValidationException | ApiException 422 MIXED_CATEGORIES
     */
    private function buildLines(array $lines, string $locale): array
    {
        if ($lines === []) {
            throw ValidationException::withMessages(['lines' => [__('validation.required', ['attribute' => __('offers.attributes.lines')])]]);
        }
        $ids = array_map(fn ($line) => (int) ($line['productId'] ?? 0), $lines);
        /** @var Collection<int, Product> $products */
        $products = Product::with('category')->whereIn('id', $ids)->get()->keyBy('id');

        $out = [];
        $seen = [];
        $groups = [];
        foreach (array_values($lines) as $i => $line) {
            $id = (int) ($line['productId'] ?? 0);
            $product = $products->get($id);
            if (! $product) {
                throw ValidationException::withMessages(["lines.$i.productId" => [__('offers.product_invalid')]]);
            }
            if (isset($seen[$id])) {
                throw ValidationException::withMessages(["lines.$i.productId" => [__('offers.product_duplicate', ['product' => $product->tr('name')])]]);
            }
            $seen[$id] = true;
            $categoryId = (int) $product->category_id;
            $groups[$categoryId] ??= [
                'id' => $categoryId,
                'slug' => $product->category?->slug,
                'name' => $product->category?->name,
                'label' => $product->category ? $product->category->tr('name', $locale) : (string) $categoryId,
                'items' => [],
            ];
            $groups[$categoryId]['items'][] = ['productSlug' => $product->slug, 'name' => $product->name];
            $out[] = [
                'productId' => $product->id,
                'snapshot' => [
                    'id' => $product->id,
                    'slug' => $product->slug,
                    'code' => $product->code,
                    'name' => $product->name,
                    'unit' => $product->unit,
                    'categoryId' => $categoryId,
                ],
                'qty' => max(1, (int) ($line['qty'] ?? 0)),
                'unitPrice' => max(1, (int) ($line['unitPrice'] ?? 0)),
                'note' => $this->cleanNote($line['note'] ?? null, 500),
            ];
        }

        if (count($groups) > 1) {
            $labels = implode(', ', array_column($groups, 'label'));
            $meta = array_values(array_map(function ($group) {
                unset($group['label']);

                return $group;
            }, $groups));
            throw new ApiException(422, 'MIXED_CATEGORIES', __('offers.mixed_categories', ['categories' => $labels]), ['categories' => $meta]);
        }
        // Setting allow_multi_factory_orders mati: penawaran juga satu pabrik asal, sama dengan checkout (422 MIXED_FACTORIES).
        $this->factoryRule->enforce(array_map(fn ($line) => $products->get($line['productId']), $out), $locale);

        return ['categoryId' => (int) array_key_first($groups), 'lines' => $out];
    }

    private function writeLines(RfqOffer $offer, array $lines): void
    {
        $currency = $offer->currencyCode();
        $subtotal = 0;
        foreach (array_values($lines) as $i => $line) {
            $offer->lines()->create([
                'product_id' => $line['productId'],
                'product_snapshot' => $line['snapshot'],
                'qty' => $line['qty'],
                'unit_price' => Money::fromMinor($line['unitPrice'], $currency),
                'note' => $line['note'],
                'sort_order' => $i,
            ]);
            $subtotal += $line['unitPrice'] * $line['qty'];
        }
        $offer->forceFill(['subtotal' => Money::fromMinor($subtotal, $currency)])->save();
        $offer->unsetRelation('lines');
    }

    /**
     * Ubah status RFQ mengikuti peristiwa penawaran (RequestWorkflow, tanpa email generik). Status sama = hanya riwayat.
     *
     * @param  array  $replace  pengganti tambahan teks riwayat offers.history.$event
     */
    private function syncRfq(QuoteRequest $rfq, string $to, ?User $actor, string $event, RfqOffer $offer, array $replace = [], ?string $extraNote = null, array $meta = []): void
    {
        $locale = $rfq->preferredLocale();
        $note = __('offers.history.'.$event, array_merge(['round' => $offer->round], $replace), $locale);
        if ($extraNote !== null && $extraNote !== '') {
            $note .= ' '.$extraNote;
        }
        $meta = array_merge(['offerId' => $offer->id, 'round' => (int) $offer->round, 'event' => $event], $meta);

        if ($rfq->status === $to) {
            $this->workflow->record($rfq, $to, $to, $actor, $note, $meta);

            return;
        }
        $fresh = $this->workflow->transition($rfq, $to, $actor, $note, [], $meta, false);
        $rfq->setRawAttributes($fresh->getAttributes(), true);
    }

    private function lockRfq(QuoteRequest $rfq): QuoteRequest
    {
        $locked = QuoteRequest::whereKey($rfq->id)->lockForUpdate()->first();
        if (! $locked) {
            throw ApiException::notFound(__('requests.not_found'));
        }

        return $locked;
    }

    private function lockOffer(QuoteRequest $rfq, RfqOffer $offer): RfqOffer
    {
        $fresh = RfqOffer::whereKey($offer->id)->lockForUpdate()->first();
        if (! $fresh || (int) $fresh->quote_request_id !== (int) $rfq->id) {
            throw ApiException::notFound(__('requests.not_found'));
        }

        return $fresh;
    }

    private function isLatest(QuoteRequest $rfq, RfqOffer $offer): bool
    {
        $latest = RfqOffer::where('quote_request_id', $rfq->id)->orderByDesc('round')->orderByDesc('id')->first(['id']);

        return $latest !== null && (int) $latest->id === (int) $offer->id;
    }

    /**
     * Pemohon yang menjawab: customer aktif dengan email PIC; RFQ tamu ditautkan ke akunnya (email terverifikasi).
     *
     * @throws ApiException 403 OFFER_EMAIL_MISMATCH | ACCOUNT_NOT_APPROVED | OFFER_EMAIL_NOT_VERIFIED; 409 OFFER_CURRENCY_MISMATCH
     */
    private function assertCustomer(QuoteRequest $rfq, User $user, RfqOffer $offer, bool $checkCurrency = true): void
    {
        if (! $user->isCustomer()) {
            throw ApiException::forbidden();
        }
        $owner = $rfq->user_id !== null && (int) $rfq->user_id === (int) $user->id;
        if (! $owner && ! $rfq->matchesEmail($user)) {
            // Akun yang tidak memiliki RFQ dan tidak tahu email PIC-nya: 404, email PIC tidak pernah dikirim.
            throw ApiException::notFound(__('requests.not_found'));
        }
        if (! $rfq->matchesEmail($user) || ($rfq->user_id !== null && ! $owner)) {
            // Hanya sampai di sini bila viewer pemilik RFQ (email akunnya berubah) atau emailnya sama dengan PIC,
            // jadi menyebut email PIC tidak membocorkan apa pun.
            throw new ApiException(403, 'OFFER_EMAIL_MISMATCH', __('offers.email_mismatch', ['email' => $rfq->pic_email]), ['email' => $rfq->pic_email]);
        }
        if (! $user->isActive()) {
            throw new ApiException(403, 'ACCOUNT_NOT_APPROVED', __('offers.not_active'), ['status' => $user->status]);
        }
        if ($rfq->user_id === null) {
            if (! $user->hasVerifiedEmail()) {
                throw new ApiException(403, 'OFFER_EMAIL_NOT_VERIFIED', __('offers.not_verified'));
            }
            $rfq->forceFill(['user_id' => $user->id])->save();
        }
        if ($checkCurrency && $offer->currencyCode() !== $user->currency()) {
            throw ApiException::conflict('OFFER_CURRENCY_MISMATCH', __('offers.currency_mismatch', [
                'offer' => $offer->currencyCode(),
                'account' => $user->currency(),
            ]), ['offerCurrency' => $offer->currencyCode(), 'accountCurrency' => $user->currency()]);
        }
    }

    /** Putaran terakhir, dari admin, masih proposed. */
    private function assertAnswerable(QuoteRequest $rfq, RfqOffer $offer): void
    {
        if (! $offer->isProposed() || ! $this->isLatest($rfq, $offer)) {
            throw $this->stale($offer);
        }
        if (! $offer->isByAdmin()) {
            throw ApiException::conflict('OFFER_NOT_ALLOWED', __('offers.not_allowed'), ['offerId' => $offer->id, 'proposedBy' => $offer->proposed_by]);
        }
    }

    /** @throws ApiException */
    private function assertCheckoutable(QuoteRequest $rfq, RfqOffer $offer, User $user): void
    {
        // Dicek lagi pada baris terkunci (RFQ tamu bisa saja baru diklaim akun lain); bukan pemilik = 404, bukan 403
        // OFFER_EMAIL_MISMATCH, agar email PIC tidak bocor lewat id penawaran yang berurutan.
        if (! $this->ownsForCheckout($rfq, $user)) {
            throw ApiException::notFound(__('requests.not_found'));
        }
        // Tamu sudah tertaut saat menerima; pada checkout user_id selalu terisi (assertCustomer mengklaimnya).
        $this->assertCustomer($rfq, $user, $offer);
        if ($offer->status === RfqOffer::STATUS_ORDERED) {
            $offer->loadMissing('order');
            throw ApiException::conflict('OFFER_NOT_ALLOWED', __('offers.ordered', ['order' => $offer->order?->number ?? '-']), [
                'offerId' => $offer->id, 'status' => $offer->status, 'orderNumber' => $offer->order?->number,
            ]);
        }
        if ($offer->isExpired()) {
            throw $this->expired($offer);
        }
        if (! $offer->isAccepted()) {
            throw ApiException::conflict('OFFER_NOT_ALLOWED', __('offers.not_accepted'), ['offerId' => $offer->id, 'status' => $offer->status]);
        }
    }

    /** Pemilik untuk checkout: email PIC sama dan RFQ milik akun ini atau belum tertaut. */
    private function ownsForCheckout(QuoteRequest $rfq, User $user): bool
    {
        return $rfq->matchesEmail($user) && ($rfq->user_id === null || (int) $rfq->user_id === (int) $user->id);
    }

    private function isOverdue(RfqOffer $offer): bool
    {
        return $offer->isExpired();
    }

    /**
     * Hasil transaksi aksi customer: putaran yang ternyata sudah lewat masa berlaku ditandai expired dalam transaksi
     * tersendiri (aksi utamanya tidak menulis apa pun) dengan notifikasi yang sama seperti scheduler, lalu 409.
     *
     * @throws ApiException 409 OFFER_EXPIRED
     */
    private function afterCustomerAction(QuoteRequest $rfq, array $result): RfqOffer
    {
        if (isset($result['expired'])) {
            $marked = $this->markExpiredNow($result['expired'], now());
            if ($marked) {
                $this->notifier->offerExpired($marked->quoteRequest, $marked);
            }
            throw $this->expired($result['expired']->fresh() ?? $result['expired']);
        }

        return $result['offer'];
    }

    /** Tandai expired dalam transaksinya sendiri bila masih terbuka dan lewat masa berlaku. */
    private function markExpiredNow(RfqOffer $offer, Carbon $now): ?RfqOffer
    {
        return DB::transaction(function () use ($offer, $now) {
            $rfq = QuoteRequest::whereKey($offer->quote_request_id)->lockForUpdate()->first();
            $fresh = RfqOffer::whereKey($offer->id)->lockForUpdate()->first();
            if (! $rfq || ! $fresh || ! $fresh->isOpenStatus() || $fresh->valid_until === null || $fresh->valid_until->gte($now)) {
                return null;
            }
            $from = $fresh->status;
            $fresh->forceFill(['status' => RfqOffer::STATUS_EXPIRED])->save();
            $this->audit->log(null, 'rfq_offer.expired [system]', $fresh, ['status' => $from], [
                'status' => RfqOffer::STATUS_EXPIRED,
                'validUntil' => optional($fresh->valid_until)->toApiString(),
                'quoteRequestId' => $fresh->quote_request_id,
            ]);
            $target = $rfq->acceptsOffers() && in_array($rfq->status, [QuoteRequest::STATUS_QUOTED, QuoteRequest::STATUS_ACCEPTED], true)
                ? QuoteRequest::STATUS_IN_PROGRESS
                : $rfq->status;
            $this->syncRfq($rfq, $target, null, 'expired', $fresh);
            $fresh->setRelation('quoteRequest', $rfq);

            return $fresh;
        });
    }

    /**
     * Masa berlaku: kosong = sekarang + rfq_offer_valid_days; harus di masa depan dan paling lama rfq_offer_max_days.
     *
     * @throws ValidationException 422 validUntil
     */
    private function validUntil(?Carbon $validUntil, Carbon $now, bool $required = false): Carbon
    {
        if ($validUntil === null) {
            return $now->copy()->addDays((int) $this->settings->get('rfq_offer_valid_days'));
        }
        if ($validUntil->lte($now)) {
            throw ValidationException::withMessages(['validUntil' => [__('offers.valid_until_past')]]);
        }
        $maxDays = (int) $this->settings->get('rfq_offer_max_days');
        if ($validUntil->gt($now->copy()->addDays($maxDays)->endOfDay())) {
            throw ValidationException::withMessages(['validUntil' => [__('offers.valid_until_max', ['days' => $maxDays])]]);
        }

        return $validUntil;
    }

    private function stale(RfqOffer $offer): ApiException
    {
        return ApiException::conflict('OFFER_STALE', __('offers.stale'), ['offerId' => $offer->id, 'status' => $offer->status]);
    }

    private function expired(RfqOffer $offer): ApiException
    {
        return ApiException::conflict('OFFER_EXPIRED', __('offers.expired'), ['offerId' => $offer->id, 'validUntil' => optional($offer->valid_until)->toApiString()]);
    }

    private function cleanNote(?string $note, int $max = 1000): ?string
    {
        $note = trim((string) $note);

        return $note === '' ? null : mb_substr($note, 0, $max);
    }

    private function dbTime(Carbon $time): string
    {
        return $time->copy()->setTimezone(config('app.timezone'))->format('Y-m-d H:i:s');
    }
}
