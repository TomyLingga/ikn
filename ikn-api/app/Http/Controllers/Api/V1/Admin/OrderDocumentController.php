<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Requests\Admin\UpdatePackingRequest;
use App\Http\Requests\Admin\UpdatePurchaseOrderRequest;
use App\Http\Resources\OrderResource;
use App\Models\Order;
use App\Services\Commerce\OrderDocumentService;

/**
 * Data cetakan invoice di order (ASUMSI A-113), modul `orders`: nomor PO/kontrak pembeli dan rincian palet & batch.
 * Mengembalikan Order lengkap agar detail dan cetakan disegarkan.
 */
class OrderDocumentController extends ApiController
{
    public function purchaseOrder(UpdatePurchaseOrderRequest $request, Order $order, OrderDocumentService $documents)
    {
        return $this->data(new OrderResource($documents->updatePurchaseOrder($order, $request->validated())));
    }

    public function packing(UpdatePackingRequest $request, Order $order, OrderDocumentService $documents)
    {
        return $this->data(new OrderResource($documents->updatePacking($order, $request->validated())));
    }
}
