<?php

namespace App\Http\Requests\Admin;

use App\Http\Requests\Concerns\CommerceAttributes;
use App\Support\PackingDetails;
use Illuminate\Foundation\Http\FormRequest;

// PUT /admin/orders/{number}/packing (ASUMSI A-113): { pallets: [{palletNo, batchNo, bags, netWeightKg}], marks, containerNo,
// sealNo }; semua opsional, body kosong = rincian dihapus. Hanya shipped/delivered/completed (409 PACKING_NOT_ALLOWED).
class UpdatePackingRequest extends FormRequest
{
    use CommerceAttributes;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return PackingDetails::rules();
    }
}
