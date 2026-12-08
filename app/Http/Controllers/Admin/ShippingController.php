<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Enums\FulfillmentStatus;
use App\Models\Order;
use App\Models\ShippingZone;
use App\Models\ShippingRate;
use App\Models\User;
use App\Services\ShippingManagementService;
use App\Services\StoreSettingsService;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ShippingController extends Controller
{
    public function __construct(
        private readonly ShippingManagementService $shippingManagement,
        private readonly StoreSettingsService $settings
    ) {}

    /*
    |--------------------------------------------------------------------------
    | Shipping Dashboard
    |--------------------------------------------------------------------------
    */

    public function index(Request $request): View
    {
        $filters = $request->validate([

            'search' => [
                'nullable',
                'string',
                'max:150',
            ],

            'fulfillment_status' => [
                'nullable',
                Rule::enum(FulfillmentStatus::class),
            ],

        ]);

        $statuses = [

            FulfillmentStatus::Preparing,

            FulfillmentStatus::Packed,

            FulfillmentStatus::AwaitingDispatch,

            FulfillmentStatus::Shipped,

            FulfillmentStatus::OutForDelivery,

            FulfillmentStatus::Delivered,

            FulfillmentStatus::DeliveryFailed,

        ];

        $baseQuery = Order::query()
            ->whereIn(
                'fulfillment_status',
                array_map(
                    fn (FulfillmentStatus $status): string =>
                        $status->value,
                    $statuses
                )
            );

        /*
        |--------------------------------------------------------------------------
        | Shipping Statistics
        |--------------------------------------------------------------------------
        */

        $stats = [

            'awaiting_dispatch' => (clone $baseQuery)
                ->where(
                    'fulfillment_status',
                    FulfillmentStatus::AwaitingDispatch->value
                )
                ->count(),

            'in_transit' => (clone $baseQuery)
                ->whereIn('fulfillment_status', [

                    FulfillmentStatus::Shipped->value,

                    FulfillmentStatus::OutForDelivery->value,

                ])
                ->count(),

            'delivered' => (clone $baseQuery)
                ->where(
                    'fulfillment_status',
                    FulfillmentStatus::Delivered->value
                )
                ->count(),

            'failed' => (clone $baseQuery)
                ->where(
                    'fulfillment_status',
                    FulfillmentStatus::DeliveryFailed->value
                )
                ->count(),

            'active_zones' => ShippingZone::query()
                ->where('is_active', true)
                ->count(),

            'active_rates' => ShippingRate::query()
                ->where('is_active', true)
                ->whereHas(
                    'shippingZone',
                    fn ($query) =>
                        $query->where('is_active', true)
                )
                ->count(),

        ];

        /*
        |--------------------------------------------------------------------------
        | Shipment Search and Filters
        |--------------------------------------------------------------------------
        */

        $query = (clone $baseQuery)
            ->with('shippingAddress');

        $search = trim($filters['search'] ?? '');

        if ($search !== '') {

            $escaped = str_replace(

                ['!', '%', '_'],

                ['!!', '!%', '!_'],

                $search

            );

            $pattern = '%' . $escaped . '%';

            $query->where(function ($query) use ($pattern) {

                $query->whereRaw(
                    "order_number LIKE ? ESCAPE '!'",
                    [$pattern]
                )

                ->orWhereRaw(
                    "customer_name LIKE ? ESCAPE '!'",
                    [$pattern]
                )

                ->orWhereRaw(
                    "tracking_number LIKE ? ESCAPE '!'",
                    [$pattern]
                )

                ->orWhereRaw(
                    "courier_name LIKE ? ESCAPE '!'",
                    [$pattern]
                );

            });
        }

        if (!empty($filters['fulfillment_status'])) {

            $query->where(
                'fulfillment_status',
                $filters['fulfillment_status']
            );

        }

        $shipments = $query
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString();

        return view('admin.shipping.index', [

            'shipments' => $shipments,

            'stats' => $stats,

            'filters' => $filters,

            'shippingSettings' =>
                $this->settings->shippingSettings(),

            'fulfillmentStatuses' => $statuses,

        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | Shipping Zones and Rates
    |--------------------------------------------------------------------------
    */

    public function zones(Request $request): View
    {
        $filters = $request->validate([

            'search' => [
                'nullable',
                'string',
                'max:150',
            ],

            'status' => [
                'nullable',
                Rule::in(['active', 'inactive']),
            ],

        ]);

        $query = ShippingZone::query()

            ->with([

                'locations' => fn ($query) =>
                    $query
                        ->orderBy('country_code')
                        ->orderBy('state')
                        ->orderBy('city'),

                'rates' => fn ($query) =>
                    $query
                        ->orderBy('sort_order')
                        ->orderBy('id'),

            ])

            ->withCount([

                'locations',

                'rates',

                'locations as active_locations_count' =>
                    fn ($query) =>
                        $query->where('is_active', true),

                'rates as active_rates_count' =>
                    fn ($query) =>
                        $query->where('is_active', true),

            ]);

        $search = trim($filters['search'] ?? '');

        if ($search !== '') {

            $escaped = str_replace(

                ['!', '%', '_'],

                ['!!', '!%', '!_'],

                $search

            );

            $query->whereRaw(

                "name LIKE ? ESCAPE '!'",

                ['%' . $escaped . '%']

            );

        }

        if (($filters['status'] ?? '') === 'active') {

            $query->where('is_active', true);

        }

        if (($filters['status'] ?? '') === 'inactive') {

            $query->where('is_active', false);

        }

        $zones = $query
            ->orderByDesc('priority')
            ->orderBy('name')
            ->paginate(10)
            ->withQueryString();

        return view('admin.shipping.zones', [

            'zones' => $zones,

            'filters' => $filters,

            'shippingSettings' =>
                $this->settings->shippingSettings(),

        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | Update Shipping Settings
    |--------------------------------------------------------------------------
    */

    public function updateSettings(
        Request $request
    ): RedirectResponse {

        DB::transaction(function () use ($request) {

            $admin = $request->user();

            $actor = User::query()
                ->whereKey($admin->id)
                ->lockForUpdate()
                ->firstOrFail();

            abort_unless(

                $actor->hasAdminPermission(
                    'shipping.manage'
                )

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

            $this->shippingManagement->updateSettings(

                $actor,

                $request->only([

                    'automatic_shipping_enabled',

                    'manual_shipping_message',

                ])

            );

        }, 3);

        return redirect()
            ->route('admin.shipping.zones')
            ->with(
                'success',
                'Shipping settings updated successfully.'
            );
    }
}