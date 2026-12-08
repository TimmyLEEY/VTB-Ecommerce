<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\ShippingZone;
use App\Models\ShippingZoneLocation;
use App\Models\ShippingRate;
use App\Models\StoreSetting;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\Auth\Access\AuthorizationException;
use Closure;

class ShippingManagementService
{
    public function __construct(
        private readonly AdminAuditService $auditService
    ) {}

    /*
    |--------------------------------------------------------------------------
    | Administrator Authorization
    |--------------------------------------------------------------------------
    */

    private function authorizedTransaction(
        User $admin,
        Closure $callback
    ): mixed {

        return DB::transaction(function () use (
            $admin,
            $callback
        ) {

            $actor = User::query()
                ->whereKey($admin->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (
                !$actor->hasAdminPermission('shipping.manage') ||

                (int) $actor->security_version !==
                (int) $admin->security_version
            ) {

                throw new AuthorizationException(
                    'You are not authorized to manage shipping.'
                );
            }

            /*
             * Serialize shipping configuration changes.
             */

            StoreSetting::query()
                ->where('key', 'automatic_shipping_enabled')
                ->lockForUpdate()
                ->firstOrFail();

            return $callback($actor);

        }, 3);
    }

    /*
    |--------------------------------------------------------------------------
    | Create Shipping Zone
    |--------------------------------------------------------------------------
    */

    public function createZone(
        User $admin,
        array $data
    ): ShippingZone {

        return $this->authorizedTransaction(
            $admin,
            function (User $actor) use ($data) {

                $validated = $this->validateZone($data);

                $zone = ShippingZone::create([

                    'name' => $validated['name'],

                    'slug' => $validated['slug'],

                    'description' =>
                        $validated['description'] ?? null,

                    'priority' => $validated['priority'],

                    'is_active' => false,

                ]);

                $this->auditService->record(
                    actor: $actor,
                    action: 'shipping.zone.created',
                    description: 'Created shipping zone: '
                        . $zone->name,
                    metadata: [
                        'zone_id' => $zone->id,
                        'slug' => $zone->slug,
                    ]
                );

                return $zone;

            }
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Update Shipping Zone
    |--------------------------------------------------------------------------
    */

    public function updateZone(
        User $admin,
        ShippingZone $zone,
        array $data
    ): ShippingZone {

        return $this->authorizedTransaction(
            $admin,
            function (User $actor) use ($zone, $data) {

                $lockedZone = ShippingZone::query()
                    ->whereKey($zone->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                $validated = $this->validateZone(
                    $data,
                    $lockedZone
                );

                $before = $lockedZone->getAttributes();

                $lockedZone->fill([

                    'name' => $validated['name'],

                    'slug' => $validated['slug'],

                    'description' =>
                        $validated['description'] ?? null,

                    'priority' => $validated['priority'],

                ]);

                $lockedZone->saveOrFail();

                $this->auditService->record(
                    actor: $actor,
                    action: 'shipping.zone.updated',
                    description: 'Updated shipping zone: '
                        . $lockedZone->name,
                    metadata: [
                        'zone_id' => $lockedZone->id,
                        'before' => $before,
                        'after' => $lockedZone->getAttributes(),
                    ]
                );

                return $lockedZone;

            }
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Activate or Deactivate Shipping Zone
    |--------------------------------------------------------------------------
    */

    public function setZoneStatus(
        User $admin,
        ShippingZone $zone,
        bool $active
    ): ShippingZone {

        return $this->authorizedTransaction(
            $admin,
            function (User $actor) use ($zone, $active) {

                $lockedZone = ShippingZone::query()
                    ->whereKey($zone->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                if ($lockedZone->is_active === $active) {
                    return $lockedZone;
                }

                if ($active) {

                    $this->assertZoneReady($lockedZone);

                }

                $lockedZone->is_active = $active;

                $lockedZone->saveOrFail();

                $this->assertAutomaticShippingReady();

                $this->auditService->record(
                    actor: $actor,
                    action: $active
                        ? 'shipping.zone.activated'
                        : 'shipping.zone.deactivated',
                    description: 'Changed shipping zone status: '
                        . $lockedZone->name,
                    metadata: [
                        'zone_id' => $lockedZone->id,
                        'is_active' => $active,
                    ]
                );

                return $lockedZone;

            }
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Add Shipping Location
    |--------------------------------------------------------------------------
    */

    public function addLocation(
        User $admin,
        ShippingZone $zone,
        array $data
    ): ShippingZoneLocation {

        return $this->authorizedTransaction(
            $admin,
            function (User $actor) use ($zone, $data) {

                $lockedZone = ShippingZone::query()
                    ->whereKey($zone->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                $validated = Validator::make($data, [

                    'country_code' => [
                        'required',
                        'string',
                        'size:2',
                        'regex:/^[A-Za-z]{2}$/',
                    ],

                    'state' => [
                        'nullable',
                        'string',
                        'max:100',
                    ],

                    'city' => [
                        'nullable',
                        'string',
                        'max:100',
                    ],

                ])->validate();

                $country = strtoupper(
                    $validated['country_code']
                );

                $state = $this->normalizeLocation(
                    $validated['state'] ?? ''
                );

                $city = $this->normalizeLocation(
                    $validated['city'] ?? ''
                );

                if ($city !== '' && $state === '') {

                    throw ValidationException::withMessages([
                        'state' =>
                            'A state or region is required for city-specific delivery.',
                    ]);
                }

                $existing = $lockedZone->locations()
                    ->get()
                    ->first(function ($location) use (
                        $country,
                        $state,
                        $city
                    ) {

                        return
                            $location->country_code === $country &&

                            $this->normalizeLocation(
                                $location->state
                            ) === $state &&

                            $this->normalizeLocation(
                                $location->city
                            ) === $city;
                    });

                if ($existing) {

                    throw ValidationException::withMessages([
                        'location' =>
                            'This location already exists in the shipping zone.',
                    ]);
                }

                $location = $lockedZone->locations()->create([

                    'country_code' => $country,

                    'state' => $state,

                    'city' => $city,

                    'is_active' => true,

                ]);

                $this->auditService->record(
                    actor: $actor,
                    action: 'shipping.location.created',
                    description: 'Added shipping location to '
                        . $lockedZone->name,
                    metadata: [
                        'zone_id' => $lockedZone->id,
                        'location_id' => $location->id,
                        'country_code' => $country,
                        'state' => $state,
                        'city' => $city,
                    ]
                );

                return $location;

            }
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Activate or Deactivate Location
    |--------------------------------------------------------------------------
    */

    public function setLocationStatus(
        User $admin,
        ShippingZone $zone,
        ShippingZoneLocation $location,
        bool $active
    ): ShippingZoneLocation {

        return $this->authorizedTransaction(
            $admin,
            function (User $actor) use (
                $zone,
                $location,
                $active
            ) {

                $lockedZone = ShippingZone::query()
                    ->whereKey($zone->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                $lockedLocation = $lockedZone->locations()
                    ->whereKey($location->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                if ($lockedLocation->is_active === $active) {
                    return $lockedLocation;
                }

                $lockedLocation->is_active = $active;

                $lockedLocation->saveOrFail();

                if ($lockedZone->is_active) {

                    $this->assertZoneReady($lockedZone);

                }

                $this->assertAutomaticShippingReady();

                $this->auditService->record(
                    actor: $actor,
                    action: 'shipping.location.status_updated',
                    description: 'Updated shipping location status.',
                    metadata: [
                        'zone_id' => $lockedZone->id,
                        'location_id' => $lockedLocation->id,
                        'is_active' => $active,
                    ]
                );

                return $lockedLocation;

            }
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Create Shipping Rate
    |--------------------------------------------------------------------------
    */

    public function createRate(
        User $admin,
        ShippingZone $zone,
        array $data
    ): ShippingRate {

        return $this->authorizedTransaction(
            $admin,
            function (User $actor) use ($zone, $data) {

                $lockedZone = ShippingZone::query()
                    ->whereKey($zone->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                $validated = $this->validateRate(
                    $lockedZone,
                    $data
                );

                $rate = $lockedZone->rates()->create(
                    array_merge($validated, [
                        'currency' => 'NGN',
                        'is_active' => false,
                    ])
                );

                $this->auditService->record(
                    actor: $actor,
                    action: 'shipping.rate.created',
                    description: 'Created shipping rate: '
                        . $rate->name,
                    metadata: [
                        'zone_id' => $lockedZone->id,
                        'rate_id' => $rate->id,
                        'amount_minor' => $rate->amount_minor,
                    ]
                );

                return $rate;

            }
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Update Shipping Rate
    |--------------------------------------------------------------------------
    */

    public function updateRate(
        User $admin,
        ShippingZone $zone,
        ShippingRate $rate,
        array $data
    ): ShippingRate {

        return $this->authorizedTransaction(
            $admin,
            function (User $actor) use (
                $zone,
                $rate,
                $data
            ) {

                $lockedZone = ShippingZone::query()
                    ->whereKey($zone->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                $lockedRate = $lockedZone->rates()
                    ->whereKey($rate->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                $validated = $this->validateRate(
                    $lockedZone,
                    $data,
                    $lockedRate
                );

                $before = $lockedRate->getAttributes();

                $lockedRate->fill($validated);

                $lockedRate->saveOrFail();

                if ($lockedZone->is_active) {

                    $this->assertZoneReady($lockedZone);

                }

                $this->assertAutomaticShippingReady();

                $this->auditService->record(
                    actor: $actor,
                    action: 'shipping.rate.updated',
                    description: 'Updated shipping rate: '
                        . $lockedRate->name,
                    metadata: [
                        'zone_id' => $lockedZone->id,
                        'rate_id' => $lockedRate->id,
                        'before' => $before,
                        'after' => $lockedRate->getAttributes(),
                    ]
                );

                return $lockedRate;

            }
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Activate or Deactivate Shipping Rate
    |--------------------------------------------------------------------------
    */

    public function setRateStatus(
        User $admin,
        ShippingZone $zone,
        ShippingRate $rate,
        bool $active
    ): ShippingRate {

        return $this->authorizedTransaction(
            $admin,
            function (User $actor) use (
                $zone,
                $rate,
                $active
            ) {

                $lockedZone = ShippingZone::query()
                    ->whereKey($zone->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                $lockedRate = $lockedZone->rates()
                    ->whereKey($rate->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                if ($lockedRate->is_active === $active) {
                    return $lockedRate;
                }

                $lockedRate->is_active = $active;

                $lockedRate->saveOrFail();

                if ($lockedZone->is_active) {

                    $this->assertZoneReady($lockedZone);

                }

                $this->assertAutomaticShippingReady();

                $this->auditService->record(
                    actor: $actor,
                    action: 'shipping.rate.status_updated',
                    description: 'Updated shipping rate status: '
                        . $lockedRate->name,
                    metadata: [
                        'zone_id' => $lockedZone->id,
                        'rate_id' => $lockedRate->id,
                        'is_active' => $active,
                    ]
                );

                return $lockedRate;

            }
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Update Shipping Settings
    |--------------------------------------------------------------------------
    */

    public function updateSettings(
        User $admin,
        array $data
    ): void {

        $this->authorizedTransaction(
            $admin,
            function (User $actor) use ($data) {

                $validated = Validator::make($data, [

                    'automatic_shipping_enabled' => [
                        'required',
                        'boolean',
                    ],

                    'manual_shipping_message' => [
                        'required',
                        'string',
                        'max:2000',
                    ],

                ])->validate();

                $automatic = (bool)
                    $validated['automatic_shipping_enabled'];

                $message = trim(
                    $validated['manual_shipping_message']
                );

                if ($message === '') {

                    throw ValidationException::withMessages([
                        'manual_shipping_message' =>
                            'Please enter a manual delivery message.',
                    ]);
                }

                $automaticSetting = StoreSetting::query()
                    ->where('key', 'automatic_shipping_enabled')
                    ->lockForUpdate()
                    ->firstOrFail();

                $messageSetting = StoreSetting::query()
                    ->where('key', 'manual_shipping_message')
                    ->lockForUpdate()
                    ->firstOrFail();

                $previousMode = $automaticSetting->value;

                $automaticSetting->value = $automatic
                    ? 'true'
                    : 'false';

                $automaticSetting->saveOrFail();

                $messageSetting->value = $message;

                $messageSetting->saveOrFail();

                $this->assertAutomaticShippingReady();

                $this->auditService->record(
                    actor: $actor,
                    action: 'shipping.settings.updated',
                    description: 'Updated store shipping settings.',
                    metadata: [
                        'previous_automatic_shipping' =>
                            $previousMode,

                        'automatic_shipping_enabled' =>
                            $automatic,
                    ]
                );

            }
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Shipping Zone Validation
    |--------------------------------------------------------------------------
    */

    private function validateZone(
        array $data,
        ?ShippingZone $zone = null
    ): array {

        $data = Validator::make($data, [

            'name' => [
                'required',
                'string',
                'max:150',
            ],

            'slug' => [
                'nullable',
                'string',
                'max:150',
            ],

            'description' => [
                'nullable',
                'string',
                'max:2000',
            ],

            'priority' => [
                'required',
                'integer',
                'min:0',
                'max:100000',
            ],

        ])->validate();

        $data['name'] = trim($data['name']);

        $data['slug'] = Str::slug(
            $data['slug'] ?? $data['name']
        );

        $unique = Rule::unique(
            'shipping_zones',
            'slug'
        );

        if ($zone) {

            $unique->ignore($zone->id);

        }

        return Validator::make($data, [

            'name' => [
                'required',
                'string',
                'max:150',
            ],

            'slug' => [
                'required',
                'string',
                'max:150',
                $unique,
            ],

            'description' => [
                'nullable',
                'string',
                'max:2000',
            ],

            'priority' => [
                'required',
                'integer',
                'min:0',
                'max:100000',
            ],

        ])->validate();
    }

    /*
    |--------------------------------------------------------------------------
    | Shipping Rate Validation
    |--------------------------------------------------------------------------
    */

    private function validateRate(
        ShippingZone $zone,
        array $data,
        ?ShippingRate $rate = null
    ): array {

        $data = Validator::make($data, [

            'name' => [
                'required',
                'string',
                'max:100',
            ],

            'code' => [
                'nullable',
                'string',
                'max:100',
            ],

            'description' => [
                'nullable',
                'string',
                'max:2000',
            ],

            'amount' => [
                'required',
                'regex:/^\d{1,9}(\.\d{1,2})?$/',
            ],

            'minimum_order' => [
                'nullable',
                'regex:/^\d{1,9}(\.\d{1,2})?$/',
            ],

            'maximum_order' => [
                'nullable',
                'regex:/^\d{1,9}(\.\d{1,2})?$/',
            ],

            'delivery_days_min' => [
                'nullable',
                'required_with:delivery_days_max',
                'integer',
                'min:0',
                'max:365',
            ],

            'delivery_days_max' => [
                'nullable',
                'required_with:delivery_days_min',
                'integer',
                'min:0',
                'max:365',
                'gte:delivery_days_min',
            ],

            'sort_order' => [
                'required',
                'integer',
                'min:0',
                'max:100000',
            ],

        ])->validate();

        $name = trim($data['name']);

        $code = Str::slug(
            $data['code'] ?? $name
        );

        $unique = Rule::unique(
            'shipping_rates',
            'code'
        )->where(
            'shipping_zone_id',
            $zone->id
        );

        if ($rate) {

            $unique->ignore($rate->id);

        }

        Validator::make([

            'name' => $name,

            'code' => $code,

        ], [

            'name' => [
                'required',
                'string',
                'max:100',
            ],

            'code' => [
                'required',
                'string',
                'max:100',
                $unique,
            ],

        ])->validate();

        $minimum = isset($data['minimum_order'])
            ? $this->toMinorUnits(
                (string) $data['minimum_order']
            )
            : null;

        $maximum = isset($data['maximum_order'])
            ? $this->toMinorUnits(
                (string) $data['maximum_order']
            )
            : null;

        if (
            $minimum !== null &&
            $maximum !== null &&
            $maximum < $minimum
        ) {

            throw ValidationException::withMessages([
                'maximum_order' =>
                    'Maximum order value cannot be lower than the minimum.',
            ]);
        }

        return [

            'name' => $name,

            'code' => $code,

            'description' =>
                $data['description'] ?? null,

            'amount_minor' => $this->toMinorUnits(
                (string) $data['amount']
            ),

            'minimum_order_minor' => $minimum,

            'maximum_order_minor' => $maximum,

            'delivery_days_min' =>
                $data['delivery_days_min'] ?? null,

            'delivery_days_max' =>
                $data['delivery_days_max'] ?? null,

            'sort_order' => $data['sort_order'],

        ];
    }

    /*
    |--------------------------------------------------------------------------
    | Validate Shipping Zone Readiness
    |--------------------------------------------------------------------------
    */

    private function assertZoneReady(
        ShippingZone $zone
    ): void {

        $hasLocations = $zone->locations()
            ->where('is_active', true)
            ->exists();

        if (!$hasLocations) {

            throw ValidationException::withMessages([
                'shipping' =>
                    'An active shipping zone must have at least one active location.',
            ]);
        }

        $hasStandardRate = $zone->rates()
            ->where('is_active', true)
            ->where('currency', 'NGN')
            ->where(function ($query) {

                $query->whereNull('minimum_order_minor')
                    ->orWhere('minimum_order_minor', 0);

            })
            ->whereNull('maximum_order_minor')
            ->exists();

        if (!$hasStandardRate) {

            throw ValidationException::withMessages([
                'shipping' =>
                    'An active shipping zone must have at least one unrestricted active delivery rate.',
            ]);
        }
    }

    /*
    |--------------------------------------------------------------------------
    | Validate Automatic Shipping Readiness
    |--------------------------------------------------------------------------
    */

    private function assertAutomaticShippingReady(): void
    {
        $setting = StoreSetting::query()
            ->where('key', 'automatic_shipping_enabled')
            ->firstOrFail();

        $enabled = filter_var(
            $setting->value,
            FILTER_VALIDATE_BOOLEAN
        );

        if (!$enabled) {
            return;
        }

        $zones = ShippingZone::query()
            ->where('is_active', true)
            ->orderBy('id')
            ->get();

        if ($zones->isEmpty()) {

            throw ValidationException::withMessages([
                'shipping' =>
                    'Configure and activate at least one shipping zone before enabling automatic shipping.',
            ]);
        }

        foreach ($zones as $zone) {

            $this->assertZoneReady($zone);

        }
    }

    /*
    |--------------------------------------------------------------------------
    | Convert Naira to Kobo Without Floating Point Arithmetic
    |--------------------------------------------------------------------------
    */

    private function toMinorUnits(
        string $amount
    ): int {

        $parts = explode('.', $amount, 2);

        $whole = (int) $parts[0];

        $fraction = str_pad(
            $parts[1] ?? '',
            2,
            '0',
            STR_PAD_RIGHT
        );

        return ($whole * 100) + (int) $fraction;
    }

    /*
    |--------------------------------------------------------------------------
    | Normalize Location
    |--------------------------------------------------------------------------
    */

    private function normalizeLocation(
        ?string $value
    ): string {

        $value = trim($value ?? '');

        $value = preg_replace(
            '/\s+/u',
            ' ',
            $value
        ) ?? '';

        return mb_strtolower(
            $value,
            'UTF-8'
        );
    }
}