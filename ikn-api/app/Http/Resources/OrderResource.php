<?php

namespace App\Http\Resources;

use App\Models\Category;
use App\Models\DeliveryTerm;
use App\Models\Order;
use App\Services\Commerce\CommerceSettings;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Bentuk `Order` lengkap (kontrak bagian 9, superset tipe FE): items, payments[], activePayment (+ alias `payment`),
 * timeline[], shippingAddress, shippingMethod (+ origins[]), deliveryTerm, paymentTerm, pickup, pickupPoints[], proforma, shipmentDetails, destinationPort,
 * freightQuotes[] + activeFreightQuote (CIF, A-89), installments[] + paymentProgress (termin, A-97), flag can*.
 * Semua uang integer satuan terkecil `currency` (IDR rupiah, USD sen; ASUMSI A-86), tanggal ISO-8601 +07:00.
 */
class OrderResource extends JsonResource
{
    /**
     * Cara serah terima order (ASUMSI A-85): kode dari kolom, keluarga/cara biaya dari snapshot; nama dan pelabuhan
     * muat dari baris delivery_terms bila masih ada (order lama hasil backfill tidak punya snapshot term).
     */
    public static function deliveryTerm(Order $order): ?array
    {
        $shipping = $order->shipping_snapshot ?? [];
        $code = $order->delivery_term ?: ($shipping['term'] ?? null);
        if (! $code) {
            return null;
        }
        $row = DeliveryTerm::where('code', $code)->first();

        return [
            'code' => $code,
            'name' => $row?->name,
            'family' => $shipping['family'] ?? $row?->family,
            'pricingMode' => $shipping['pricingMode'] ?? $row?->pricing_mode,
            'loadingPort' => $row?->loading_port,
        ];
    }

    public function toArray($request): array
    {
        /** @var Order $order */
        $order = $this->resource;
        $order->loadMissing(self::eager());
        foreach ($order->items as $item) {
            $item->setRelation('order', $order);
        }
        $active = $order->activePayment();
        $shipping = $order->shipping_snapshot;
        $activeQuote = null;

        return [
            'id' => $order->id,
            'number' => $order->number,
            'invoiceNumber' => $order->invoice_number,
            // Nomor PO/kontrak pembeli (ASUMSI A-113): diisi customer saat checkout, diubah admin; null bila kosong.
            'poNumber' => $order->po_number,
            'poDate' => optional($order->po_date)->toDateString(),
            // Data cetakan invoice dari kategori order (ASUMSI A-113): format lokal sp|contract, penanda tangan (kategori, lalu
            // pengaturan checkout), kop/kaki gambar kategori (null = pengaturan situs A-83), dan tampil/tidaknya kaki halaman.
            'invoiceProfile' => self::invoiceProfile($order),
            // Kategori produk order (ASUMSI A-102): menentukan prefix nomor invoice; null untuk order lama campuran.
            'category' => $order->category ? $order->category->toSummary() : null,
            // Order dari penawaran harga RFQ (ASUMSI A-106): { offerId, round, rfqNumber }; null untuk order keranjang.
            'rfqOffer' => $order->rfqOfferSummary(),
            'date' => optional($order->created_at)->toApiString(),
            'status' => $order->status,
            'paymentStatus' => $order->payment_status,
            'locale' => $order->locale,
            'currency' => $order->currencyCode(),
            'customer' => [
                'id' => $order->user_id,
                'name' => $order->customerName(),
                'company' => $order->customerCompany(),
                'pic' => $order->customerPic(),
                'email' => $order->customerEmail(),
                'phone' => $order->customer_snapshot['phone'] ?? null,
                'taxId' => $order->customer_snapshot['taxId'] ?? null,
                'market' => $order->customer_snapshot['market'] ?? null,
                'countryCode' => $order->customer_snapshot['countryCode'] ?? null,
                'companyAddress' => $order->customer_snapshot['companyAddress'] ?? null,
            ],
            'items' => OrderItemResource::collection($order->items)->resolve(),
            'subtotal' => $order->subtotalInt(),
            'discountTotal' => $order->discountTotalInt(),
            'shippingTotal' => $order->shippingTotalInt(),
            'feeTotal' => $order->feeTotalInt(),
            'fees' => $order->fees_snapshot ?? [],
            'taxTotal' => $order->taxTotalInt(),
            'taxRate' => $order->taxRateNumber(),
            'priceIncludesTax' => (bool) $order->price_includes_tax,
            'uniqueCode' => (int) $order->unique_code,
            'grandTotal' => $order->grandTotalInt(),
            'voucherCode' => $order->voucher_code,
            'shippingMethod' => $shipping ? [
                'rateId' => $shipping['rateId'] ?? null,
                'zoneId' => $shipping['zoneId'] ?? null,
                'label' => $shipping['label'] ?? null,
                'eta' => $shipping['eta'] ?? null,
                'amount' => (int) ($shipping['amount'] ?? $order->shippingTotalInt()),
                'type' => $shipping['type'] ?? null,
                'weightGram' => (int) ($shipping['weightGram'] ?? 0),
                'volumeCm3' => (int) ($shipping['volumeCm3'] ?? 0),
                'distanceKm' => isset($shipping['distanceKm']) ? (int) $shipping['distanceKm'] : null,
                'breakdown' => $shipping['breakdown'] ?? null,
                // Rincian ongkir zona per pabrik asal (ASUMSI A-90); null untuk order sebelum A-90 dan term tanpa tarif zona.
                'origins' => $shipping['origins'] ?? null,
                // CIF (ASUMSI A-89): rincian baris ongkir yang disepakati + id penawaran; null sebelum disepakati / untuk term lain.
                'lines' => $shipping['lines'] ?? null,
                'quoteId' => $shipping['quoteId'] ?? null,
            ] : null,
            'shippingAddress' => $order->shipping_address_snapshot,
            // Pelabuhan tujuan CIF yang dipilih customer saat checkout (ASUMSI A-89); null untuk term lain.
            'destinationPort' => $order->destinationPort(),
            'deliveryTerm' => self::deliveryTerm($order),
            // Syarat pembayaran ekspor yang dibekukan saat checkout (ASUMSI A-87); null untuk order lokal.
            'paymentTerm' => $order->paymentTerm(),
            // Titik ambil Loco yang dibekukan saat checkout; null untuk order diantar.
            'pickup' => $order->pickupPoint(),
            // Semua titik ambil, satu per pabrik asal item (ASUMSI A-90); [] untuk order diantar. `pickup` = titik pertama.
            'pickupPoints' => $order->pickupPoints(),
            'courier' => $order->courier,
            'trackingNumber' => $order->tracking_number,
            // Order FOB/CIF (ASUMSI A-88): data kapal/B/L saat shipped on board; null untuk order darat/Loco atau sebelum dikirim.
            'isPort' => $order->isPort(),
            'shipmentDetails' => $order->shipmentDetails(),
            'note' => $order->note,
            'cancelReason' => $order->cancel_reason,
            'paymentDueAt' => optional($order->payment_due_at)->toApiString(),
            'paidAt' => optional($order->paid_at)->toApiString(),
            'shippedAt' => optional($order->shipped_at)->toApiString(),
            'deliveredAt' => optional($order->delivered_at)->toApiString(),
            'completedAt' => optional($order->completed_at)->toApiString(),
            'cancelledAt' => optional($order->cancelled_at)->toApiString(),
            'expiredAt' => optional($order->expired_at)->toApiString(),
            'activePayment' => $active ? (new PaymentResource($active))->resolve() : null,
            'payment' => $active ? (new PaymentResource($active))->resolve() : null, // alias kontrak bagian 9 (contoh 201)
            'payments' => PaymentResource::collection($order->payments)->resolve(),
            // Termin pembayaran (ASUMSI A-97): [] untuk order satu pembayaran penuh. paymentProgress selalu ada:
            // { currency, paidTotal, outstandingTotal, status unpaid|partial|paid }.
            'installments' => self::installments($order),
            'paymentProgress' => $order->paymentProgress(),
            'timeline' => $order->histories->map(fn ($h) => [
                'id' => $h->id,
                'status' => $h->to_status,
                'fromStatus' => $h->from_status,
                'at' => optional($h->created_at)->toApiString(),
                'note' => $h->note,
                'actorType' => $h->actor_type,
                'actor' => $h->actor ? ['id' => $h->actor->id, 'name' => $h->actor->name] : null,
                'meta' => $h->meta,
            ])->values()->all(),
            // Catatan perjalanan dari admin di antara "Dikirim" dan "Diterima" (ASUMSI A-70).
            'trackingUpdates' => $order->trackingUpdates->map(fn ($u) => $u->toSummary())->values()->all(),
            // Lampiran admin (ASUMSI A-74); berkas privat, diunduh lewat GET /files/{media}.
            'attachments' => $order->attachments->where('kind', '!=', \App\Models\OrderAttachment::KIND_SIGNED_INVOICE)->map(fn ($a) => $a->toSummary())->values()->all(),
            'canAttach' => in_array($order->status, Order::PAID_STATUSES, true),
            // Scan invoice bertanda tangan (ASUMSI A-103): satu per order, null bila belum diunggah. Diunggah lewat
            // POST /admin/orders/{n}/attachments kind=signed_invoice (canAttach), diunduh lewat GET /files/{media}.
            'signedInvoice' => optional($order->attachments->firstWhere('kind', \App\Models\OrderAttachment::KIND_SIGNED_INVOICE))->toSummary(),
            // Proforma invoice yang bisa diedit admin (ASUMSI A-88): nomor PI/{order} tetap + revisi; null sebelum pertama disimpan.
            'proforma' => $order->proforma ? $order->proforma->setRelation('order', $order)->toSummary() : null,
            'canEditProforma' => $order->canEditProforma(),
            // Penawaran ongkir CIF (ASUMSI A-89): semua putaran (terbaru dulu), yang masih proposed, metode bayar yang
            // ditunda sampai penawaran disetujui, dan flag aksi customer/admin.
            'freightQuotes' => $order->freightQuotes->map(fn ($q) => $q->toSummary())->values()->all(),
            'activeFreightQuote' => ($activeQuote = $order->activeFreightQuote()) ? $activeQuote->toSummary() : null,
            'pendingPaymentMethod' => is_array($order->pending_payment_method) ? [
                'code' => $order->pending_payment_method['code'] ?? null,
                'bankAccountId' => isset($order->pending_payment_method['bankAccountId']) ? (int) $order->pending_payment_method['bankAccountId'] : null,
            ] : null,
            'canAcceptFreightQuote' => $order->canAcceptFreightQuote(),
            'canCounterFreightQuote' => $order->canCounterFreightQuote(),
            'canQuoteFreight' => $order->canQuoteFreight(),
            'canAddTracking' => $order->canAddTracking(),
            'canEditPacking' => $order->canEditPacking(),
            'canCancel' => $order->canCancel(),
            'canUploadProof' => $order->canUploadProof(),
            'canChangePayment' => $order->canChangePayment(),
            'canConfirmReceived' => $order->canConfirmReceived(),
            'canComplete' => $order->canComplete(),
            'canReview' => $order->canReview(),
            'createdAt' => optional($order->created_at)->toApiString(),
            'updatedAt' => optional($order->updated_at)->toApiString(),
        ];
    }

    /** Data cetakan invoice per kategori order (ASUMSI A-113); order tanpa kategori = format sp + pengaturan umum. */
    public static function invoiceProfile(Order $order): array
    {
        $category = $order->category;
        $settings = app(CommerceSettings::class);
        $ownSigner = $category && trim((string) $category->invoice_signer_name) !== '';
        $text = fn ($value) => is_string($value) && trim($value) !== '' ? trim($value) : null;

        return [
            'style' => $category ? $category->invoiceStyle() : Category::INVOICE_STYLE_SP,
            'signerName' => $ownSigner ? $text($category->invoice_signer_name) : $text($settings->get('invoice_signer_name')),
            'signerTitle' => $ownSigner ? $text($category->invoice_signer_title) : $text($settings->get('invoice_signer_title')),
            'headerImage' => $category && $category->invoice_header_media_id ? optional($category->invoiceHeader)->toSummary() : null,
            'footerImage' => $category && $category->invoice_footer_media_id ? optional($category->invoiceFooter)->toSummary() : null,
            'showFooter' => $category ? (bool) ($category->invoice_show_footer ?? true) : true,
        ];
    }

    /** installments[] dengan payment per termin diambil dari payments order yang sudah dimuat (tanpa query per baris). */
    public static function installments(Order $order): array
    {
        $byInstallment = $order->payments->groupBy('installment_id');

        return $order->installments->map(function ($row) use ($order, $byInstallment) {
            $row->setRelation('order', $order);
            $row->setRelation('payments', $byInstallment->get($row->id, collect())->values());

            return (new OrderInstallmentResource($row))->resolve();
        })->values()->all();
    }

    public static function eager(): array
    {
        return [
            'items.product', 'category.invoiceHeader', 'category.invoiceFooter', 'reviews', 'histories.actor', 'trackingUpdates.author', 'attachments.media', 'attachments.author', 'proforma.editor', 'freightQuotes.creator',
            'payments.paymentMethod', 'payments.bankAccount', 'payments.proof', 'payments.verifier', 'payments.installment', 'installments',
        ];
    }
}
