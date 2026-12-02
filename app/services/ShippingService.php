<?php

namespace App\Services;

use App\Models\ShippingZone;
use App\Models\ShippingZoneLocation;
use App\Models\ShippingRate;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

class ShippingService
{
    public function __construct(
        private readonly StoreSettingsService $settings
    ) {
    }

    /**
     * Retrieve available delivery options.
     */
    public function getOptions(
        string $countryCode,
        ?string $state,
        ?string $city,
        int $subtotalMinor,
        string $currency = 'NGN'
    ): array {

        $countryCode = strtoupper(trim($countryCode));

        $state = $this->normalizeLocation($state);

        $city = $this->normalizeLocation($city);

        $currency = strtoupper(trim($currency));

        if (
            !preg_match('/^[A-Z]{2}$/', $countryCode) ||
            $subtotalMinor < 0 ||
            $currency !== 'NGN'
        ) {
            throw ValidationException::withMessages([
                'shipping' => 'Invalid delivery or order information.',
            ]);
        }

        /*
        |--------------------------------------------------------------------------
        | Manual delivery
        |--------------------------------------------------------------------------
        */

        if (!$this->settings->automaticShippingEnabled()) {

            return [

                'mode' => 'manual',

                'available' => true,

                'requires_selection' => false,

                'zone' => null,

                'rates' => [],

                'shipping_fee_minor' => 0,

                'shipping_fee_formatted' => null,

                'currency' => $currency,

                'message' => $this->settings
                    ->manualShippingMessage(),

            ];
        }

        /*
        |--------------------------------------------------------------------------
        | Automatic delivery
        |--------------------------------------------------------------------------
        */

        $zone = $this->resolveZone(
            $countryCode,
            $state,
            $city
        );

        if (!$zone) {

            return $this->unavailableResponse(
                $currency,
                'Automatic delivery is not currently available for this destination. Please contact VTB support.'
            );
        }

        $rates = $this->getAvailableRates(
            $zone,
            $subtotalMinor,
            $currency
        );

        if ($rates->isEmpty()) {

            return $this->unavailableResponse(
                $currency,
                'No delivery method is currently available for this order.'
            );
        }

        return [

            'mode' => 'automatic',

            'available' => true,

            'requires_selection' => true,

            'zone' => [

                'id' => $zone->id,

                'name' => $zone->name,

            ],

            'rates' => $rates
                ->map(fn (ShippingRate $rate) =>
                    $this->formatRate($rate)
                )
                ->values()
                ->all(),

            'shipping_fee_minor' => null,

            'shipping_fee_formatted' => null,

            'currency' => $currency,

            'message' =>
                'Select your preferred delivery method.',

        ];
    }

    /**
     * Resolve the most specific shipping zone.
     */
    public function resolveZone(
        string $countryCode,
        ?string $state = null,
        ?string $city = null
    ): ?ShippingZone {

        $countryCode = strtoupper(trim($countryCode));

        $state = $this->normalizeLocation($state);

        $city = $this->normalizeLocation($city);

        $locations = ShippingZoneLocation::query()

            ->where('country_code', $countryCode)

            ->where('is_active', true)

            ->whereHas('shippingZone', function ($query) {

                $query->where('is_active', true);

            })

            ->with('shippingZone')

            ->get();

        $matches = $locations

            ->filter(function ($location) use (
                $state,
                $city
            ) {

                $locationState = $this->normalizeLocation(
                    $location->state
                );

                $locationCity = $this->normalizeLocation(
                    $location->city
                );

                $stateMatches = $locationState === '' ||
                    $locationState === $state;

                $cityMatches = $locationCity === '' ||
                    $locationCity === $city;

                return $stateMatches && $cityMatches;

            })

            ->map(function ($location) {

                $specificity = 0;

                if ($this->normalizeLocation($location->state) !== '') {

                    $specificity += 2;

                }

                if ($this->normalizeLocation($location->city) !== '') {

                    $specificity += 1;

                }

                return [

                    'zone' => $location->shippingZone,

                    'specificity' => $specificity,

                    'priority' => $location
                        ->shippingZone
                        ->priority,

                ];

            })

            ->sort(function ($first, $second) {

                return
                    ($second['specificity'] <=> $first['specificity'])

                    ?: ($second['priority'] <=> $first['priority'])

                    ?: ($first['zone']->id <=> $second['zone']->id);

            })

            ->values();

        return $matches->first()['zone'] ?? null;
    }

    /**
     * Retrieve eligible rates for a shipping zone.
     */
    public function getAvailableRates(
        ShippingZone $zone,
        int $subtotalMinor,
        string $currency = 'NGN'
    ): Collection {

        return $zone->rates()

            ->where('is_active', true)

            ->where('currency', $currency)

            ->where(function ($query) use ($subtotalMinor) {

                $query

                    ->whereNull('minimum_order_minor')

                    ->orWhere(
                        'minimum_order_minor',
                        '<=',
                        $subtotalMinor
                    );

            })

            ->where(function ($query) use ($subtotalMinor) {

                $query

                    ->whereNull('maximum_order_minor')

                    ->orWhere(
                        'maximum_order_minor',
                        '>=',
                        $subtotalMinor
                    );

            })

            ->orderBy('sort_order')

            ->orderBy('amount_minor')

            ->orderBy('id')

            ->get();
    }

    /**
     * Validate the selected shipping method.
     *
     * Never trust a delivery fee supplied by the browser.
     */
    public function validateSelection(
        string $countryCode,
        ?string $state,
        ?string $city,
        int $subtotalMinor,
        ?int $shippingRateId = null,
        string $currency = 'NGN'
    ): array {

        $options = $this->getOptions(

            $countryCode,

            $state,

            $city,

            $subtotalMinor,

            $currency

        );

        /*
        |--------------------------------------------------------------------------
        | Manual delivery selection
        |--------------------------------------------------------------------------
        */

        if ($options['mode'] === 'manual') {

            if ($shippingRateId !== null) {

                throw ValidationException::withMessages([

                    'shipping_rate_id' =>
                        'Delivery settings have changed. Please review your order.',

                ]);
            }

            return [

                'mode' => 'manual',

                'shipping_zone_id' => null,

                'shipping_zone_name' => null,

                'shipping_rate_id' => null,

                'shipping_method' => 'Manual delivery arrangement',

                'shipping_fee_minor' => 0,

                'currency' => $currency,

                'delivery_days_min' => null,

                'delivery_days_max' => null,

                'message' => $options['message'],

            ];
        }

        /*
        |--------------------------------------------------------------------------
        | Automatic delivery selection
        |--------------------------------------------------------------------------
        */

        if (!$options['available']) {

            throw ValidationException::withMessages([

                'shipping' => $options['message'],

            ]);
        }

        if (!$shippingRateId) {

            throw ValidationException::withMessages([

                'shipping_rate_id' =>
                    'Please select a delivery method.',

            ]);
        }

        $rate = collect($options['rates'])
            ->firstWhere('id', $shippingRateId);

        if (!$rate) {

            throw ValidationException::withMessages([

                'shipping_rate_id' =>
                    'The selected delivery method is no longer available. Please review your order.',

            ]);
        }

        return [

            'mode' => 'automatic',

            'shipping_zone_id' => $options['zone']['id'],

            'shipping_zone_name' => $options['zone']['name'],

            'shipping_rate_id' => $rate['id'],

            'shipping_method' => $rate['name'],

            'shipping_fee_minor' => $rate['amount_minor'],

            'currency' => $currency,

            'delivery_days_min' => $rate['delivery_days_min'],

            'delivery_days_max' => $rate['delivery_days_max'],

            'message' => $rate['description'],

        ];
    }

    /**
     * Format shipping rate for checkout.
     */
    private function formatRate(
        ShippingRate $rate
    ): array {

        return [

            'id' => $rate->id,

            'name' => $rate->name,

            'code' => $rate->code,

            'description' => $rate->description,

            'currency' => $rate->currency,

            'amount_minor' => $rate->amount_minor,

            'amount_formatted' => $rate->amount_formatted,

            'delivery_days_min' => $rate->delivery_days_min,

            'delivery_days_max' => $rate->delivery_days_max,

            'delivery_estimate' => $rate->delivery_estimate,

        ];
    }

    /**
     * Return an unavailable delivery response.
     */
    private function unavailableResponse(
        string $currency,
        string $message
    ): array {

        return [

            'mode' => 'automatic',

            'available' => false,

            'requires_selection' => false,

            'zone' => null,

            'rates' => [],

            'shipping_fee_minor' => null,

            'shipping_fee_formatted' => null,

            'currency' => $currency,

            'message' => $message,

        ];
    }

    /**
     * Normalize geographical names.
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