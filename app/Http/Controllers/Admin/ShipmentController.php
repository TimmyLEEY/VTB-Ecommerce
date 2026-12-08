<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Enums\FulfillmentStatus;
use App\Models\Order;
use App\Models\User;
use App\Services\ShipmentService;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Closure;

class ShipmentController extends Controller
{
    public function __construct(
        private readonly ShipmentService $shipmentService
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
    | Individual Shipment Details
    |--------------------------------------------------------------------------
    */

    public function show(
        Order $order
    ): View {

        abort_unless(

            in_array(
                $order->fulfillment_status,
                ShipmentService::SHIPMENT_STATUSES,
                true
            ),

            404

        );

        $order->load([

            'shippingAddress',

            'items',

        ]);

        $shipmentHistory = $order
            ->statusHistories()
            ->where('status_type', 'fulfillment')
            ->get();

        return view('admin.shipping.shipment', [

            'order' => $order,

            'shipmentHistory' => $shipmentHistory,

            'canEditTracking' =>
                $this->shipmentService
                    ->canEditTracking($order),

            'availableTransitions' =>
                $this->shipmentService
                    ->availableTransitions($order),

            'canManageOrders' =>
                auth()->user()
                    ->hasAdminPermission('orders.manage'),

        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | Update Tracking Information
    |--------------------------------------------------------------------------
    */

    public function updateTracking(
        Request $request,
        Order $order
    ): RedirectResponse {

        $updatedOrder = $this->execute(

            $request,

            function (User $actor) use (
                $request,
                $order
            ) {

                return $this->shipmentService
                    ->updateTracking(

                        $actor,

                        $order,

                        $request->only([

                            'courier_name',

                            'tracking_number',

                            'tracking_url',

                        ])

                    );

            }

        );

        return redirect()
            ->route(
                'admin.shipping.shipments.show',
                $updatedOrder
            )
            ->with(
                'success',
                'Courier and tracking information updated successfully.'
            );
    }

    /*
    |--------------------------------------------------------------------------
    | Update Shipment Status
    |--------------------------------------------------------------------------
    */

    public function updateStatus(
        Request $request,
        Order $order
    ): RedirectResponse {

        $validated = $request->validate([

            'fulfillment_status' => [

                'required',

                Rule::enum(FulfillmentStatus::class),

            ],

            'reason' => [

                'nullable',

                'string',

                'max:500',

            ],

        ]);

        $newStatus = FulfillmentStatus::from(
            $validated['fulfillment_status']
        );

        $updatedOrder = $this->execute(

            $request,

            function (User $actor) use (
                $order,
                $newStatus,
                $validated
            ) {

                return $this->shipmentService
                    ->updateStatus(

                        admin: $actor,

                        order: $order,

                        newStatus: $newStatus,

                        reason: $validated['reason'] ?? null

                    );

            }

        );

        return redirect()
            ->route(
                'admin.shipping.shipments.show',
                $updatedOrder
            )
            ->with(
                'success',
                'Shipment status updated successfully.'
            );
    }
}