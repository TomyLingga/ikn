<?php

namespace App\Services\Commerce;

use App\Exceptions\ApiException;
use App\Models\Order;
use App\Support\PackingDetails;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Data dokumen invoice di order (ASUMSI A-113): nomor PO/kontrak pembeli (diisi saat checkout, diubah admin) dan rincian
 * palet & batch (diisi admin saat dikirim atau sesudahnya). Perubahan admin dicatat middleware audit.
 */
class OrderDocumentService
{
    /** Kolom order dari body { poNumber?, poDate? }: teks dirapikan, kosong = null, tanggal hanya bersama nomornya. */
    public static function purchaseOrderAttributes(array $data): array
    {
        $number = isset($data['poNumber']) && is_string($data['poNumber']) ? trim(preg_replace('/\s+/u', ' ', $data['poNumber'])) : '';
        $date = $data['poDate'] ?? null;

        return [
            'po_number' => $number === '' ? null : mb_substr($number, 0, 64),
            'po_date' => $number === '' || ! $date ? null : Carbon::parse($date, config('app.timezone'))->toDateString(),
        ];
    }

    public function updatePurchaseOrder(Order $order, array $data): Order
    {
        DB::transaction(function () use ($order, $data) {
            $locked = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();
            $locked->forceFill(self::purchaseOrderAttributes($data))->save();
        });

        return $order->fresh();
    }

    /** @throws ApiException 409 PACKING_NOT_ALLOWED sebelum barang dikirim atau setelah order batal */
    public function updatePacking(Order $order, array $data): Order
    {
        DB::transaction(function () use ($order, $data) {
            $locked = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();
            if (! $locked->canEditPacking()) {
                throw ApiException::conflict('PACKING_NOT_ALLOWED', __('commerce.packing_not_allowed'), ['status' => $locked->status]);
            }
            $locked->shipment_details = PackingDetails::merge($locked->shipment_details, PackingDetails::normalize($data));
            $locked->save();
        });

        return $order->fresh();
    }
}
