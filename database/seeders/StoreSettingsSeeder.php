<?php

namespace Database\Seeders;

use App\Models\StoreSetting;
use Illuminate\Database\Seeder;

class StoreSettingsSeeder extends Seeder
{
    public function run(): void
    {
        $settings = [

            [

                'key' => 'automatic_shipping_enabled',

                'value' => 'false',

                'type' => 'boolean',

                'group' => 'shipping',

                'label' => 'Automatic delivery charges',

                'description' =>
                    'Calculate and include delivery fees during checkout.',

                'is_public' => true,

            ],

            [

                'key' => 'manual_shipping_message',

                'value' =>
                    'Our delivery partner will contact you after your order is confirmed to arrange delivery and agree on the delivery charges. Delivery is not included in this payment.',

                'type' => 'text',

                'group' => 'shipping',

                'label' => 'Manual delivery message',

                'description' =>
                    'Message displayed to customers when automatic delivery charges are disabled.',

                'is_public' => true,

            ],

        ];

        foreach ($settings as $setting) {

            StoreSetting::firstOrCreate(

                [
                    'key' => $setting['key'],
                ],

                $setting

            );

        }
    }
}