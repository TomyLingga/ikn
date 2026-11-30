<?php

namespace App\Http\Requests\Admin;

use App\Http\Requests\Concerns\CatalogAttributes;
use Illuminate\Foundation\Http\FormRequest;

// PUT /admin/settings (kontrak 11.5): parsial, kunci camelCase; validasi rentang juga diulang di CommerceSettings.
class CommerceSettingsRequest extends FormRequest
{
    use CatalogAttributes;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'paymentDueHours' => ['sometimes', 'required', 'integer', 'min:1', 'max:720'],
            'uniqueCodeEnabled' => ['sometimes', 'required', 'boolean'],
            'taxRate' => ['sometimes', 'required', 'numeric', 'min:0', 'max:100'],
            'priceIncludesTax' => ['sometimes', 'required', 'boolean'],
            'autoCompleteDays' => ['sometimes', 'required', 'integer', 'min:0', 'max:90'],
            'reminderHoursBeforeDue' => ['sometimes', 'required', 'integer', 'min:0', 'max:168'],
            // Ekspor (ASUMSI A-86): pajak term ekspor (bawaan 0) dan batas bayar order USD (bawaan 120 jam).
            'exportTaxRate' => ['sometimes', 'required', 'numeric', 'min:0', 'max:100'],
            'exportPaymentDueHours' => ['sometimes', 'required', 'integer', 'min:1', 'max:720'],
            // Penawaran ongkir CIF (ASUMSI A-89): masa berlaku bawaan (hari) dan batas tunggu sebelum batal otomatis (hari).
            'freightQuoteValidDays' => ['sometimes', 'required', 'integer', 'min:1', 'max:90'],
            'freightQuoteMaxDays' => ['sometimes', 'required', 'integer', 'min:1', 'max:365'],
            'rfqOfferValidDays' => ['sometimes', 'required', 'integer', 'min:1', 'max:90'],
            'rfqOfferMaxDays' => ['sometimes', 'required', 'integer', 'min:1', 'max:365'],
            'rfqOfferAllowVoucher' => ['sometimes', 'required', 'boolean'],
            'allowMultiFactoryOrders' => ['sometimes', 'required', 'boolean'],
            // Termin pembayaran (ASUMSI A-97): pengingat N hari sebelum jatuh tempo dan tiap N hari selama terlambat (0 = mati).
            'installmentRemindBeforeDays' => ['sometimes', 'required', 'integer', 'min:0', 'max:60'],
            'installmentRemindOverdueDays' => ['sometimes', 'required', 'integer', 'min:0', 'max:60'],
            // invoicePrefix tidak diterima lagi (2026-11-30): prefix invoice diatur per kategori produk. Kunci itu diabaikan
            // (tidak divalidasi, tidak disimpan); setting internal invoice_prefix hanya cadangan untuk order tanpa kategori.
            'invoiceSignerName' => ['sometimes', 'nullable', 'string', 'max:120'],
            'invoiceSignerTitle' => ['sometimes', 'nullable', 'string', 'max:120'],
            'invoiceCc' => ['sometimes', 'nullable', 'string', 'max:120'],
            // Titik asal ongkir dan titik ambil Loco = /admin/factory-locations (ASUMSI A-90); di sini hanya faktor jalan.
            'shippingRoadFactor' => ['sometimes', 'required', 'numeric', 'min:1', 'max:3'],
        ];
    }
}
