<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ShippingZone;
use App\Models\ShippingZoneLocation;
use App\Models\User;
use App\Services\ShippingManagementService;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Closure;

class ShippingZoneController extends Controller
{
    public function __construct(
        private readonly ShippingManagementService $shippingManagement
    ) {}

    /*
    |--------------------------------------------------------------------------
    | Secure Administrator Transaction
    |--------------------------------------------------------------------------
    */

    private function execute(
        Request $request,
        Closure $callback
    ): mixed {

        return DB::transaction(function () use (
            $request,
            $callback
        ) {

            $admin = $request->user();

            $actor = User::query()
                ->whereKey($admin->id)
                ->lockForUpdate()
                ->firstOrFail();

            abort_unless(

                $actor->hasAdminPermission('shipping.manage')

                && (int) $actor->security_version
                    === (int) $admin->security_version

                && (int) $request->session()->get(
                    'security_version'
                ) === (int) $actor->security_version

                && (int) $request->session()->get(
                    'security_user_id'
                ) === (int) $actor->id,

                403

            );

            return $callback($actor);

        }, 3);
    }

    /*
    |--------------------------------------------------------------------------
    | Create Zone
    |--------------------------------------------------------------------------
    */

    public function store(
        Request $request
    ): RedirectResponse {

        $this->execute(
            $request,
            function (User $actor) use ($request) {

                return $this->shippingManagement->createZone(

                    $actor,

                    $request->only([

                        'name',

                        'slug',

                        'description',

                        'priority',

                    ])

                );

            }
        );

        return redirect()
            ->route('admin.shipping.zones')
            ->with(
                'success',
                'Shipping zone created successfully.'
            );
    }

    /*
    |--------------------------------------------------------------------------
    | Update Zone
    |--------------------------------------------------------------------------
    */

    public function update(
        Request $request,
        ShippingZone $zone
    ): RedirectResponse {

        $this->execute(
            $request,
            function (User $actor) use ($request, $zone) {

                return $this->shippingManagement->updateZone(

                    $actor,

                    $zone,

                    $request->only([

                        'name',

                        'slug',

                        'description',

                        'priority',

                    ])

                );

            }
        );

        return redirect()
            ->route('admin.shipping.zones')
            ->with(
                'success',
                'Shipping zone updated successfully.'
            );
    }

    /*
    |--------------------------------------------------------------------------
    | Change Zone Status
    |--------------------------------------------------------------------------
    */

    public function updateStatus(
        Request $request,
        ShippingZone $zone
    ): RedirectResponse {

        $validated = $request->validate([

            'is_active' => [
                'required',
                'boolean',
            ],

        ]);

        $this->execute(
            $request,
            function (User $actor) use ($zone, $validated) {

                return $this->shippingManagement->setZoneStatus(

                    $actor,

                    $zone,

                    (bool) $validated['is_active']

                );

            }
        );

        return redirect()
            ->route('admin.shipping.zones')
            ->with(
                'success',
                'Shipping zone status updated successfully.'
            );
    }

    /*
    |--------------------------------------------------------------------------
    | Add Location
    |--------------------------------------------------------------------------
    */

    public function storeLocation(
        Request $request,
        ShippingZone $zone
    ): RedirectResponse {

        $this->execute(
            $request,
            function (User $actor) use ($request, $zone) {

                return $this->shippingManagement->addLocation(

                    $actor,

                    $zone,

                    $request->only([

                        'country_code',

                        'state',

                        'city',

                    ])

                );

            }
        );

        return redirect()
            ->route('admin.shipping.zones')
            ->with(
                'success',
                'Shipping location added successfully.'
            );
    }

    /*
    |--------------------------------------------------------------------------
    | Change Location Status
    |--------------------------------------------------------------------------
    */

    public function updateLocationStatus(
        Request $request,
        ShippingZone $zone,
        ShippingZoneLocation $location
    ): RedirectResponse {

        $validated = $request->validate([

            'is_active' => [
                'required',
                'boolean',
            ],

        ]);

        $this->execute(
            $request,
            function (User $actor) use (
                $zone,
                $location,
                $validated
            ) {

                return $this->shippingManagement
                    ->setLocationStatus(

                        $actor,

                        $zone,

                        $location,

                        (bool) $validated['is_active']

                    );

            }
        );

        return redirect()
            ->route('admin.shipping.zones')
            ->with(
                'success',
                'Shipping location status updated successfully.'
            );
    }
}