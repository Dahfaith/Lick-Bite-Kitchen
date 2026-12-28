<?php

namespace App\Http\Controllers\Account;

use App\Http\Controllers\Controller;
use App\Http\Requests\Account\StoreCustomerAddressRequest;
use App\Http\Requests\Account\UpdateCustomerAddressRequest;
use App\Models\Branch;
use App\Models\CustomerAddress;
use App\Models\User;
use App\Services\Customer\CustomerAddressService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class CustomerAddressController extends Controller
{
    public function __construct(private readonly CustomerAddressService $addressService) {}

    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', CustomerAddress::class);

        /** @var User $user */
        $user = $request->user();

        $addresses = $user->addresses()
            ->with('branch:id,name,slug,city')
            ->orderByDesc('is_default')
            ->latest('id')
            ->get();

        $branches = Branch::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name', 'slug', 'city', 'state']);

        return Inertia::render('settings/addresses', [
            'addresses' => $addresses,
            'branches' => $branches,
        ]);
    }

    public function store(StoreCustomerAddressRequest $request): RedirectResponse
    {
        Gate::authorize('create', CustomerAddress::class);

        /** @var User $user */
        $user = $request->user();

        $validated = $request->validated();
        $validated['state'] = $validated['state'] ?? 'Osun';

        $this->addressService->create($user, $validated);

        return back()->with('status', 'Address saved.');
    }

    public function update(UpdateCustomerAddressRequest $request, CustomerAddress $address): RedirectResponse
    {
        Gate::authorize('update', $address);

        $validated = $request->validated();
        $validated['state'] = $validated['state'] ?? $address->state;

        $this->addressService->update($address, $validated);

        return back()->with('status', 'Address updated.');
    }

    public function setDefault(CustomerAddress $address): RedirectResponse
    {
        Gate::authorize('update', $address);

        $this->addressService->setDefault($address);

        return back()->with('status', 'Default delivery address updated.');
    }

    public function destroy(CustomerAddress $address): RedirectResponse
    {
        Gate::authorize('delete', $address);

        $this->addressService->delete($address);

        return back()->with('status', 'Address deleted.');
    }
}
