<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ShippingZone;
use App\Models\ShippingRate;
use App\Models\User;
use App\Services\ShippingManagementService;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Closure;

class ShippingRateController extends Controller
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
    | Allowed Shipping Rate Fields
    |--------------------------------------------------------------------------
    */

    private function rateData(
        Request $request
    ): array {

        return $request->only([

            'name',

            'code',

            'description',

            'amount',

            'minimum_order',

            'maximum_order',

            'delivery_days_min',

            'delivery_days_max',

            'sort_order',

        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | Create Rate
    |--------------------------------------------------------------------------
    */

    public function store(
        Request $request,
        ShippingZone $zone
    ): RedirectResponse {

        $this->execute(
            $request,
            function (User $actor) use ($request, $zone) {

                return $this->shippingManagement->createRate(

                    $actor,

                    $zone,

                    $this->rateData($request)

                );

            }
        );

        return redirect()
            ->route('admin.shipping.zones')
            ->with(
                'success',
                'Shipping rate created successfully.'
            );
    }

    /*
    |--------------------------------------------------------------------------
    | Update Rate
    |--------------------------------------------------------------------------
    */

    public function update(
        Request $request,
        ShippingZone $zone,
        ShippingRate $rate
    ): RedirectResponse {

        $this->execute(
            $request,
            function (User $actor) use (
                $request,
                $zone,
                $rate
            ) {

                return $this->shippingManagement->updateRate(

                    $actor,

                    $zone,

                    $rate,

                    $this->rateData($request)

                );

            }
        );

        return redirect()
            ->route('admin.shipping.zones')
            ->with(
                'success',
                'Shipping rate updated successfully.'
            );
    }

    /*
    |--------------------------------------------------------------------------
    | Change Rate Status
    |--------------------------------------------------------------------------
    */

    public function updateStatus(
        Request $request,
        ShippingZone $zone,
        ShippingRate $rate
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
                $rate,
                $validated
            ) {

                return $this->shippingManagement->setRateStatus(

                    $actor,

                    $zone,

                    $rate,

                    (bool) $validated['is_active']

                );

            }
        );

        return redirect()
            ->route('admin.shipping.zones')
            ->with(
                'success',
                'Shipping rate status updated successfully.'
            );
    }
}