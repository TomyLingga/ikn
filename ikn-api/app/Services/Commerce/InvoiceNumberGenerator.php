<?php

namespace App\Services\Commerce;

use App\Models\Category;
use App\Models\Order;
use App\Models\OrderProforma;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Nomor invoice dan proforma dari pola per kategori (ASUMSI A-113, menggantikan prefix A-102). Satu-satunya tempat
 * nomor dokumen diterbitkan; dipanggil di dalam transaksi (advisory lock per bingkai sampai transaksi selesai).
 *
 * - Pola: kategori order punya tiga pola (invoice lokal, invoice ekspor, proforma ekspor; lihat DocumentNumberTemplate).
 *   Order tanpa kategori (order campuran lama) memakai pola turunan dari setting commerce `invoice_prefix`.
 * - Pasar: order USD (customer ekspor) memakai pola ekspor, order lain pola lokal.
 * - Urutan: per bingkai (pola dirender tanpa {urut}). Nomor berikutnya = terbesar di bingkai itu + 1, dibaca dari nomor
 *   invoice yang sudah terbit (regex dari bingkai, jadi nomor lama tanpa nol depan ikut dihitung) dan dari nomor urut
 *   yang sudah dipesan proforma di bingkai yang sama (order_proformas.sequence_frame/sequence). Tidak ada tabel penghitung.
 * - Proforma memesan nomor urut di bingkai invoice ekspor pada tanggal proforma; invoice order itu memakai urutan dan
 *   periode yang sama (PINV/021/2026 → INV/021/2026), juga bila dibayar di bulan berikutnya. Order ekspor tanpa proforma
 *   mendapat urutan baru saat dibayar. Nomor yang sudah terbit (invoice maupun proforma "PI/{order}" lama) tidak diubah.
 */
class InvoiceNumberGenerator
{
    public const LOCK_KEY = 'invoice_number';

    public const ROMAN_MONTHS = DocumentNumberTemplate::ROMAN_MONTHS;

    public function __construct(private CommerceSettings $settings)
    {
    }

    /** Nomor invoice order ini (dipanggil saat order paid). */
    public function forOrder(Order $order, ?Carbon $date = null): string
    {
        $date = ($date ?? now())->copy();
        $templates = $this->templatesFor($order);

        if (! $this->isExport($order)) {
            return $this->allocate($templates['local'], $date)['number'];
        }

        // Proforma yang sudah memesan urutan: invoice memakai urutan + periode yang sama selama bingkainya masih sama.
        $proforma = OrderProforma::where('order_id', $order->id)->whereNotNull('sequence')->first();
        if ($proforma && $proforma->period_date) {
            $period = Carbon::parse($proforma->period_date->toDateString(), config('app.timezone'))->setTime(12, 0);
            $frame = DocumentNumberTemplate::frame($templates['export'], $period);
            if ($frame === $proforma->sequence_frame) {
                $this->lock($frame);
                $number = DocumentNumberTemplate::render($templates['export'], (int) $proforma->sequence, $period);
                if (! Order::where('invoice_number', $number)->where('id', '!=', $order->id)->exists()) {
                    return $number;
                }
            }
        }

        return $this->allocate($templates['export'], $date)['number'];
    }

    /**
     * Pesan nomor urut proforma di bingkai invoice ekspor (dipanggil ProformaService saat proforma pertama dibuat).
     *
     * @return array{number: string, sequence: int, frame: string, period: Carbon}
     */
    public function reserveProforma(Order $order, ?Carbon $date = null): array
    {
        $date = ($date ?? now())->copy();
        $templates = $this->templatesFor($order);

        // Proforma dibuat setelah invoice terbit (order sudah dibayar): pakai urutan + periode invoice itu, jangan memesan
        // urutan baru (PINV harus sama dengan INV-nya dan seri invoice tidak boleh bolong).
        if ($order->invoice_number && $order->paid_at) {
            $period = $order->paid_at->copy();
            $frame = DocumentNumberTemplate::frame($templates['export'], $period);
            if (preg_match(DocumentNumberTemplate::regex($frame), $order->invoice_number, $m)) {
                $number = DocumentNumberTemplate::render($templates['proforma'], (int) $m[1], $period);
                if (! OrderProforma::where('doc_number', $number)->exists()) {
                    return ['number' => $number, 'sequence' => (int) $m[1], 'frame' => $frame, 'period' => $period];
                }
            }
        }

        $allocation = $this->allocate($templates['export'], $date, fn (int $sequence) => OrderProforma::where(
            'doc_number', DocumentNumberTemplate::render($templates['proforma'], $sequence, $date)
        )->exists());

        return [
            'number' => DocumentNumberTemplate::render($templates['proforma'], $allocation['sequence'], $date),
            'sequence' => $allocation['sequence'],
            'frame' => $allocation['frame'],
            'period' => $date,
        ];
    }

    /** Pola yang berlaku untuk order ini: kategori order, atau turunan prefix cadangan bila order tanpa kategori. */
    public function templatesFor(Order $order): array
    {
        $category = $order->category_id ? Category::find($order->category_id) : null;
        $fallback = trim((string) $this->settings->get('invoice_prefix'), '/ ');

        return $category ? $category->numberTemplates($fallback) : DocumentNumberTemplate::fromPrefix($fallback);
    }

    public function isExport(Order $order): bool
    {
        return $order->currencyCode() === 'USD';
    }

    /**
     * Nomor urut berikutnya di bingkai pola untuk tanggal ini (kunci per bingkai). $taken = pemeriksaan tambahan untuk
     * nomor turunan (proforma) agar perubahan pola tidak pernah menghasilkan nomor ganda.
     *
     * @return array{number: string, sequence: int, frame: string}
     */
    public function allocate(string $template, Carbon $date, ?callable $taken = null): array
    {
        $frame = DocumentNumberTemplate::frame($template, $date);
        $this->lock($frame);

        $pattern = DocumentNumberTemplate::regex($frame);
        $sequence = (int) OrderProforma::where('sequence_frame', $frame)->max('sequence');
        foreach (Order::where('invoice_number', 'like', DocumentNumberTemplate::like($frame))->pluck('invoice_number') as $existing) {
            if (preg_match($pattern, $existing, $m)) {
                $sequence = max($sequence, (int) $m[1]);
            }
        }

        do {
            $sequence++;
            $number = DocumentNumberTemplate::render($template, $sequence, $date);
        } while (Order::where('invoice_number', $number)->exists() || ($taken && $taken($sequence)));

        return ['number' => $number, 'sequence' => $sequence, 'frame' => $frame];
    }

    /** Satu kunci per bingkai: penerbitan di bingkai yang sama berjalan berurutan, bingkai lain tidak menunggu. */
    private function lock(string $frame): void
    {
        DB::statement('SELECT pg_advisory_xact_lock(hashtext(?))', [self::LOCK_KEY.':'.$frame]);
    }
}
