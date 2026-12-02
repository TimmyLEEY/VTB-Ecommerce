<?php

namespace App\Services;

use App\Models\StoreSetting;
use RuntimeException;

class StoreSettingsService
{
    public function get(
        string $key,
        mixed $default = null
    ): mixed {

        $setting = StoreSetting::query()
            ->where('key', $key)
            ->first();

        if (!$setting) {

            return $default;

        }

        if ($setting->value === null) {

            return $default;

        }

        return match ($setting->type) {

            'boolean' => filter_var(
                $setting->value,
                FILTER_VALIDATE_BOOLEAN,
                FILTER_NULL_ON_FAILURE
            ) ?? $default,

            'integer' => filter_var(
                $setting->value,
                FILTER_VALIDATE_INT
            ) !== false
                ? (int) $setting->value
                : $default,

            'json' => json_decode(
                $setting->value,
                true
            ) ?? $default,

            'string', 'text' => $setting->value,

            default => throw new RuntimeException(
                'Unsupported store setting type.'
            ),

        };
    }

    public function automaticShippingEnabled(): bool
    {
        return $this->get(
            'automatic_shipping_enabled',
            false
        ) === true;
    }

    public function shippingMode(): string
    {
        return $this->automaticShippingEnabled()
            ? 'automatic'
            : 'manual';
    }

    public function manualShippingMessage(): string
    {
        return (string) $this->get(

            'manual_shipping_message',

            'Our delivery partner will contact you after your order is confirmed to arrange delivery and agree on the delivery charges.'

        );
    }

    public function shippingSettings(): array
    {
        $enabled = $this->automaticShippingEnabled();

        return [

            'automatic_shipping_enabled' => $enabled,

            'shipping_mode' => $enabled
                ? 'automatic'
                : 'manual',

            'manual_shipping_message' =>
                $this->manualShippingMessage(),

        ];
    }
}