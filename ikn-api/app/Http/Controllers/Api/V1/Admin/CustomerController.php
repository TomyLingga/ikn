<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Exceptions\ApiException;
use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Requests\Admin\SetCustomerPasswordRequest;
use App\Http\Requests\Admin\UpdateCustomerMarketRequest;
use App\Http\Requests\Admin\UpdateCustomerStatusRequest;
use App\Http\Resources\AdminCustomerListResource;
use App\Http\Resources\AdminCustomerResource;
use App\Models\CustomerProfile;
use App\Models\User;
use App\Services\Account\CustomerMarketService;
use App\Services\Account\CustomerPasswordService;
use App\Services\Account\CustomerStatusService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

// Admin customers (kontrak 11.4, 11.9), modul `customers`. Aksi tulis dicatat middleware audit.
class CustomerController extends ApiController
{
    public function index(Request $request)
    {
        $request->validate([
            'status' => ['nullable', 'string', Rule::in(User::STATUSES)],
            'market' => ['nullable', 'string', Rule::in(CustomerProfile::MARKETS)],
            'q' => ['nullable', 'string', 'max:120'],
        ]);

        $query = User::customers()->with('profile')->withCount('addresses');

        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }

        // Pasar (ASUMSI A-86): customer tanpa baris profil dihitung lokal.
        if ($market = $request->query('market')) {
            $query->where(function ($w) use ($market) {
                $w->whereHas('profile', fn ($p) => $p->where('market', $market));
                if ($market === CustomerProfile::MARKET_LOCAL) {
                    $w->orWhereDoesntHave('profile');
                }
            });
        }

        if ($q = trim((string) $request->query('q'))) {
            $like = '%'.addcslashes($q, '%_\\').'%';
            $query->where(function ($w) use ($like) {
                $w->where('name', 'ILIKE', $like)
                    ->orWhere('email', 'ILIKE', $like)
                    ->orWhereHas('profile', fn ($p) => $p->where('company', 'ILIKE', $like)->orWhere('phone', 'ILIKE', $like));
            });
        }

        return $this->paginated($query->orderByDesc('created_at')->paginate($this->perPage()), AdminCustomerListResource::class, ['counts' => $this->statusCounts(User::customers(), User::STATUSES)]);
    }

    public function show(User $customer)
    {
        return $this->data(new AdminCustomerResource($this->assertCustomer($customer)));
    }

    public function updateStatus(UpdateCustomerStatusRequest $request, User $customer, CustomerStatusService $service)
    {
        $customer = $service->transition(
            $this->assertCustomer($customer),
            $request->input('status'),
            $request->input('reason'),
            $request->user(),
            $request->input('market')
        );

        return $this->data(new AdminCustomerResource($customer->fresh()), 200, ['message' => __('account.status_updated')]);
    }

    /** Ubah pasar customer (ASUMSI A-86); 409 CUSTOMER_HAS_OPEN_ORDERS bila masih ada order berjalan. */
    public function updateMarket(UpdateCustomerMarketRequest $request, User $customer, CustomerMarketService $markets)
    {
        $customer = $markets->change($this->assertCustomer($customer), $request->input('market'));

        return $this->data(new AdminCustomerResource($customer->fresh()), 200, ['message' => __('account.market_updated')]);
    }

    /** Kirim tautan reset kata sandi ke email customer (ASUMSI A-108); 429 bila baru saja dikirim. */
    public function sendPasswordResetLink(User $customer, CustomerPasswordService $passwords)
    {
        $customer = $this->assertCustomer($customer);
        $minutes = $passwords->sendResetLink($customer);

        return $this->data(
            ['ok' => true, 'sentTo' => $customer->email, 'expiresInMinutes' => $minutes],
            200,
            ['message' => __('account.admin_reset_link_sent', ['email' => $customer->email, 'minutes' => $minutes])]
        );
    }

    /** Set kata sandi baru (ASUMSI A-108): semua sesi/token customer dicabut, customer menerima email tanpa kata sandi. */
    public function setPassword(SetCustomerPasswordRequest $request, User $customer, CustomerPasswordService $passwords)
    {
        $revoked = $passwords->setPassword(
            $this->assertCustomer($customer),
            (string) $request->input('password'),
            $request->boolean('requireChange', true)
        );

        return $this->data(['ok' => true] + $revoked, 200, ['message' => __('account.admin_password_set')]);
    }

    private function assertCustomer(User $user): User
    {
        if (! $user->isCustomer()) {
            throw ApiException::notFound();
        }

        return $user;
    }
}
