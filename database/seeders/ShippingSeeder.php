<?php

namespace Database\Seeders;

use App\Models\ShippingZone;
use App\Models\ShippingZoneLocation;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class ShippingSeeder extends Seeder
{
    public function run(): void
    {
        $zones = [

            [

                'name' => 'Lagos',

                'slug' => 'lagos',

                'description' => 'Delivery within Lagos State.',

                'priority' => 100,

                'locations' => [

                    ['NG', 'Lagos', ''],

                ],

            ],

            [

                'name' => 'Abuja',

                'slug' => 'abuja',

                'description' => 'Federal Capital Territory.',

                'priority' => 100,

                'locations' => [

                    ['NG', 'Federal Capital Territory', ''],

                    ['NG', 'FCT', ''],

                    ['NG', 'Abuja', ''],

                ],

            ],

            [

                'name' => 'Southwest Nigeria',

                'slug' => 'southwest-nigeria',

                'description' =>
                    'Southwestern states outside Lagos.',

                'priority' => 50,

                'locations' => [

                    ['NG', 'Ogun', ''],

                    ['NG', 'Oyo', ''],

                    ['NG', 'Osun', ''],

                    ['NG', 'Ondo', ''],

                    ['NG', 'Ekiti', ''],

                ],

            ],

            [

                'name' => 'Other Nigerian States',

                'slug' => 'other-nigeria',

                'description' =>
                    'General Nigerian delivery zone.',

                'priority' => 10,

                'locations' => [

                    ['NG', '', ''],

                ],

            ],

            [

                'name' => 'United Kingdom',

                'slug' => 'united-kingdom',

                'description' => 'United Kingdom delivery.',

                'priority' => 50,

                'locations' => [

                    ['GB', '', ''],

                ],

            ],

            [

                'name' => 'United States',

                'slug' => 'united-states',

                'description' => 'United States delivery.',

                'priority' => 50,

                'locations' => [

                    ['US', '', ''],

                ],

            ],

            [

                'name' => 'Canada',

                'slug' => 'canada',

                'description' => 'Canada delivery.',

                'priority' => 50,

                'locations' => [

                    ['CA', '', ''],

                ],

            ],

            [

                'name' => 'Europe',

                'slug' => 'europe',

                'description' =>
                    'Selected European destinations.',

                'priority' => 50,

                'locations' => [

                    ['DE', '', ''],

                    ['FR', '', ''],

                ],

            ],

            [

                'name' => 'Other African Destinations',

                'slug' => 'other-african-destinations',

                'description' =>
                    'Selected African destinations.',

                'priority' => 50,

                'locations' => [

                    ['GH', '', ''],

                    ['ZA', '', ''],

                    ['KE', '', ''],

                ],

            ],

            [

                'name' => 'Other International Destinations',

                'slug' => 'other-international',

                'description' =>
                    'Additional international destinations.',

                'priority' => 50,

                'locations' => [

                    ['AE', '', ''],

                    ['AU', '', ''],

                ],

            ],

        ];

        DB::transaction(function () use ($zones) {

            foreach ($zones as $data) {

                $zone = ShippingZone::firstOrCreate(

                    [
                        'slug' => $data['slug'],
                    ],

                    [

                        'name' => $data['name'],

                        'description' => $data['description'],

                        'priority' => $data['priority'],

                        'is_active' => false,

                    ]

                );

                foreach ($data['locations'] as $location) {

                    ShippingZoneLocation::firstOrCreate(

                        [

                            'shipping_zone_id' => $zone->id,

                            'country_code' => $location[0],

                            'state' => $location[1],

                            'city' => $location[2],

                        ],

                        [

                            'is_active' => true,

                        ]

                    );

                }

            }

        });
    }
}