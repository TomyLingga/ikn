<?php

namespace App\Http\Controllers\Api\V1\Admin\Concerns;

use App\Http\Resources\RequestSummaryResource;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

// Daftar admin RFQ/sampel: filter status, pencarian, rentang tanggal dibuat; meta.counts per status (sepanjang waktu).
trait ListsCustomerRequests
{
    /** @param  class-string<\App\Models\QuoteRequest|\App\Models\SampleRequest>  $class */
    protected function listRequests(Request $request, string $class)
    {
        $status = $request->query('status');
        $statuses = $class::STATUSES;
        $tz = config('app.timezone');

        $query = $class::query()->with('items')
            ->when(in_array($status, $statuses, true), fn ($q) => $q->where('status', $status))
            ->when($status === 'open', fn ($q) => $q->whereIn('status', $class::OPEN_STATUSES))
            ->search($request->query('q'))
            ->when($request->query('from'), fn ($q, $from) => $q->where('created_at', '>=', Carbon::parse($from, $tz)->startOfDay()))
            ->when($request->query('to'), fn ($q, $to) => $q->where('created_at', '<=', Carbon::parse($to, $tz)->endOfDay()))
            ->orderByDesc('id');

        return $this->paginated($query->paginate($this->perPage()), RequestSummaryResource::class, [
            'counts' => $this->statusCounts($class::query(), $statuses),
        ]);
    }
}
