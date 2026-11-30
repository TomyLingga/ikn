<?php

namespace App\Services\Requests;

use App\Models\SampleRequest;
use App\Models\User;
use Illuminate\Support\Carbon;

/**
 * Permintaan sampel (ASUMSI A-101). Disetujui = penanggung ongkir wajib (ikn|customer) + catatan opsional;
 * ditolak = alasan wajib; dikirim = kurir + nomor resi (+ tanggal kirim). Ongkir yang ditanggung pemohon dibayar di
 * luar aplikasi: aplikasi hanya mencatat penanggung, status, dan resi.
 */
class SampleRequestService
{
    public function __construct(private RequestIntake $intake, private RequesterData $requester, private RequestWorkflow $workflow)
    {
    }

    public function submit(array $data, ?User $customer, array $source = []): SampleRequest
    {
        $same = (bool) ($data['shippingSameAsCompany'] ?? false);
        $shipping = $this->requester->address(
            $same ? (array) $data['companyAddress'] : (array) $data['shippingAddress'],
            $same ? 'companyAddress' : 'shippingAddress'
        );

        /** @var SampleRequest $request */
        $request = $this->intake->create(SampleRequest::class, $data, [
            'shipping_same_as_company' => $same,
            'shipping_address' => $shipping,
        ], $customer, $source);

        return $request;
    }

    /**
     * Perubahan status oleh admin. $data = input tervalidasi UpdateSampleRequestStatusRequest.
     *
     * @throws \App\Exceptions\ApiException 409 INVALID_TRANSITION
     */
    public function changeStatus(SampleRequest $request, array $data, User $admin): SampleRequest
    {
        $to = (string) $data['status'];
        $note = $data['note'] ?? null;
        $attributes = [];
        $meta = [];

        switch ($to) {
            case SampleRequest::STATUS_APPROVED:
                $attributes = ['shipping_payer' => $data['shippingPayer'], 'decision_note' => $note];
                $meta = ['shippingPayer' => $data['shippingPayer']];
                break;
            case SampleRequest::STATUS_REJECTED:
                $attributes = ['decision_note' => $note];
                break;
            case SampleRequest::STATUS_SHIPPED:
                $shippedAt = ! empty($data['shippedAt']) ? Carbon::parse($data['shippedAt']) : now();
                $attributes = ['courier' => trim((string) $data['courier']), 'tracking_number' => trim((string) $data['trackingNumber']), 'shipped_at' => $shippedAt];
                $meta = ['courier' => $attributes['courier'], 'trackingNumber' => $attributes['tracking_number'], 'shippedAt' => $shippedAt->toApiString()];
                break;
            case SampleRequest::STATUS_DELIVERED:
                $attributes = ['delivered_at' => ! empty($data['deliveredAt']) ? Carbon::parse($data['deliveredAt']) : now()];
                break;
        }

        return $this->workflow->transition($request, $to, $admin, $note, $attributes, $meta);
    }
}
