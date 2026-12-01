<?php

namespace App\Http\Requests\Admin;

use App\Http\Requests\Concerns\CommerceAttributes;
use Illuminate\Foundation\Http\FormRequest;

// PUT /admin/orders/{number}/purchase-order (ASUMSI A-113): { poNumber: string|null, poDate: date|null }; kosong = dihapus.
class UpdatePurchaseOrderRequest extends FormRequest
{
    use CommerceAttributes;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return self::purchaseOrderRules();
    }

    /** Dipakai juga CheckoutRequest: nomor PO/kontrak opsional, tanggal hanya bersama nomornya. */
    public static function purchaseOrderRules(): array
    {
        return [
            'poNumber' => ['nullable', 'string', 'max:64', 'required_with:poDate'],
            'poDate' => ['nullable', 'date_format:Y-m-d'],
        ];
    }
}
