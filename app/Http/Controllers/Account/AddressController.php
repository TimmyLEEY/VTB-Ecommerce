<?php

namespace App\Http\Controllers\Account;

use App\Http\Controllers\Controller;
use App\Http\Requests\Account\StoreAddressRequest;
use App\Http\Requests\Account\UpdateAddressRequest;
use App\Models\Address;
use App\Models\User;

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Http\RedirectResponse;

use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class AddressController extends Controller
{
    /**
     * Display saved delivery addresses.
     */
    public function index(Request $request): Response
    {
        Gate::authorize(
            'viewAny',
            Address::class
        );

        $user = $request->user();

        $addresses = $user->addresses()
            ->orderByDesc('is_default')
            ->orderByDesc('updated_at')
            ->orderByDesc('id')
            ->get();

        return response()
            ->view('account.addresses', [

                'user' => $user,

                'addresses' => $addresses,

                'countries' => config(
                    'shipping.countries',
                    []
                ),

                'maximumAddresses' => (int) config(
                    'shipping.maximum_saved_addresses',
                    10
                ),

            ])
            ->header(
                'Cache-Control',
                'private, no-store, max-age=0'
            )
            ->header(
                'Referrer-Policy',
                'no-referrer'
            );
    }


    /**
     * Save a new delivery address.
     */
    public function store(
        StoreAddressRequest $request
    ): RedirectResponse {

        $data = $request->validated();

        $userId = $request->user()->getKey();

        $makeDefault = $request->boolean(
            'make_default'
        );

        DB::transaction(function () use (
            $data,
            $userId,
            $makeDefault
        ) {

            $user = $this->lockCustomer($userId);

            $count = $user->addresses()->count();

            $maximum = (int) config(
                'shipping.maximum_saved_addresses',
                10
            );

            if ($count >= $maximum) {

                throw ValidationException::withMessages([

                    'address_limit' =>
                        "You can save a maximum of {$maximum} delivery addresses.",

                ]);
            }

            $shouldBeDefault = $count === 0
                || $makeDefault
                || !$user->addresses()
                    ->where('is_default', true)
                    ->exists();

            if ($shouldBeDefault) {

                $user->addresses()
                    ->where('is_default', true)
                    ->update([
                        'is_default' => false,
                    ]);

            }

            $address = $user->addresses()->make(

                Arr::except(
                    $data,
                    ['make_default']
                )

            );

            $address->is_default = $shouldBeDefault;

            $address->save();

        }, 3);

        return $this->successRedirect(
            'Your delivery address has been saved.'
        );
    }


    /**
     * Update an existing delivery address.
     */
    public function update(
        UpdateAddressRequest $request,
        Address $address
    ): RedirectResponse {

        $data = $request->validated();

        $userId = $request->user()->getKey();

        $addressId = $address->getKey();

        $makeDefault = $request->boolean(
            'make_default'
        );

        DB::transaction(function () use (
            $data,
            $userId,
            $addressId,
            $makeDefault
        ) {

            $user = $this->lockCustomer($userId);

            $address = $user->addresses()
                ->whereKey($addressId)
                ->lockForUpdate()
                ->firstOrFail();

            $address->fill(

                Arr::except(
                    $data,
                    ['make_default']
                )

            );

            if ($makeDefault) {

                $user->addresses()
                    ->where('id', '!=', $addressId)
                    ->where('is_default', true)
                    ->update([
                        'is_default' => false,
                    ]);

                $address->is_default = true;

            }

            $address->save();

            $this->ensureDefaultAddress($user);

        }, 3);

        return $this->successRedirect(
            'Your delivery address has been updated.'
        );
    }


    /**
     * Select a default delivery address.
     */
    public function setDefault(
        Request $request,
        Address $address
    ): RedirectResponse {

        Gate::authorize(
            'setDefault',
            $address
        );

        $userId = $request->user()->getKey();

        $addressId = $address->getKey();

        DB::transaction(function () use (
            $userId,
            $addressId
        ) {

            $user = $this->lockCustomer($userId);

            $address = $user->addresses()
                ->whereKey($addressId)
                ->lockForUpdate()
                ->firstOrFail();

            if ($address->is_default) {
                return;
            }

            $user->addresses()
                ->where('is_default', true)
                ->update([
                    'is_default' => false,
                ]);

            $address->is_default = true;

            $address->save();

        }, 3);

        return $this->successRedirect(
            'Your default delivery address has been updated.'
        );
    }


    /**
     * Delete a saved delivery address.
     */
    public function destroy(
        Request $request,
        Address $address
    ): RedirectResponse {

        Gate::authorize(
            'delete',
            $address
        );

        $userId = $request->user()->getKey();

        $addressId = $address->getKey();

        DB::transaction(function () use (
            $userId,
            $addressId
        ) {

            $user = $this->lockCustomer($userId);

            $address = $user->addresses()
                ->whereKey($addressId)
                ->lockForUpdate()
                ->firstOrFail();

            $address->delete();

            $this->ensureDefaultAddress($user);

        }, 3);

        return $this->successRedirect(
            'Your delivery address has been removed.'
        );
    }


    /**
     * Serialize address changes for each customer.
     */
    private function lockCustomer($userId): User
    {
        $user = User::query()
            ->whereKey($userId)
            ->lockForUpdate()
            ->firstOrFail();

        abort_unless(

            $user->isActive()
            && $user->isCustomer()
            && $user->hasVerifiedEmail(),

            403

        );

        return $user;
    }


    /**
     * Ensure that a customer with saved addresses
     * has a default delivery address.
     */
    private function ensureDefaultAddress(
        User $user
    ): void {

        $hasDefault = $user->addresses()
            ->where('is_default', true)
            ->exists();

        if ($hasDefault) {
            return;
        }

        $replacement = $user->addresses()
            ->orderByDesc('updated_at')
            ->orderByDesc('id')
            ->lockForUpdate()
            ->first();

        if ($replacement) {

            $replacement->is_default = true;

            $replacement->save();

        }
    }


    /**
     * Return a successful private redirect.
     */
    private function successRedirect(
        string $message
    ): RedirectResponse {

        return redirect()
            ->route('account.addresses')
            ->with('success', $message)
            ->header(
                'Cache-Control',
                'private, no-store'
            );
    }
}