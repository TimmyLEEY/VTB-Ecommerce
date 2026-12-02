<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use App\Models\Product;
use App\Models\ProductImage;

class ProductImageSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function () {

            // =====================================
            // FIND THE PARENT PRODUCT
            // =====================================

            $product = Product::where(
                'sku',
                'VTB-TEE-SIG'
            )->first();

            if (!$product) {

                throw new \RuntimeException(
                    'VTB Signature Tee not found. '
                    . 'Run ProductSeeder first.'
                );

            }


            // =====================================
            // AVAILABLE PRODUCT COLOURS
            // =====================================

            $colors = [
                'pink',
                'black',
                'white',
                'cream',
                'charcoal',
            ];

            $extensions = [
                'jpg',
                'png',
                'jpeg',
                'webp',
            ];

            $sortOrder = 0;

            $imageCount = 0;

            $missingCount = 0;

            $firstFrontImage = null;

            $firstAvailableImage = null;


            // =====================================
            // REGISTER IMAGES FOR EACH COLOUR
            // =====================================

            foreach ($colors as $color) {

                foreach (['front', 'back'] as $view) {

                    $imagePath = null;


                    // Search supported image extensions.

                    foreach ($extensions as $extension) {

                        $path =
                            "images/products/{$color}-{$view}.{$extension}";

                        if (is_file(public_path($path))) {

                            $imagePath = $path;

                            break;

                        }

                    }


                    // Skip missing photographs.

                    if (!$imagePath) {

                        $this->command->warn(
                            "Missing image: {$color}-{$view}"
                        );

                        $missingCount++;

                        continue;

                    }


                    // =================================
                    // SAVE PRODUCT IMAGE
                    // =================================

                    $image = ProductImage::updateOrCreate(
                        [
                            'product_id' => $product->id,

                            'image_path' => $imagePath,
                        ],
                        [
                            'alt_text' =>
                                $product->name
                                . ' - '
                                . ucfirst($color)
                                . ' - '
                                . ucfirst($view)
                                . ' View',

                            'color' => ucfirst($color),

                            'sort_order' => $sortOrder,

                            'is_primary' => false,
                        ]
                    );


                    // Remember the first available image.

                    if (!$firstAvailableImage) {

                        $firstAvailableImage = $image;

                    }


                    // Prefer a front photograph as primary.

                    if (
                        !$firstFrontImage &&
                        $view === 'front'
                    ) {

                        $firstFrontImage = $image;

                    }


                    $sortOrder++;

                    $imageCount++;


                    $this->command->info(
                        'Registered: '
                        . ucfirst($color)
                        . ' - '
                        . ucfirst($view)
                        . ' | '
                        . $imagePath
                    );

                }

            }


            // =====================================
            // SET THE PRIMARY PRODUCT IMAGE
            // =====================================

            $primaryImage =
                $firstFrontImage ?? $firstAvailableImage;

            if ($primaryImage) {

                ProductImage::where(
                    'product_id',
                    $product->id
                )->update([
                    'is_primary' => false,
                ]);

                $primaryImage->update([
                    'is_primary' => true,
                ]);

                $this->command->info(
                    'Primary image: '
                    . $primaryImage->image_path
                );

            }


            // =====================================
            // SEEDING SUMMARY
            // =====================================

            $this->command->newLine();

            $this->command->info(
                'VTB product image seeding completed!'
            );

            $this->command->info(
                'Product: ' . $product->name
            );

            $this->command->info(
                'Images registered: ' . $imageCount
            );

            if ($missingCount > 0) {

                $this->command->warn(
                    'Missing photographs: ' . $missingCount
                );

            }

        });
    }
}
