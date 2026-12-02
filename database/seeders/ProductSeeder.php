<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\ProductImage;
use Illuminate\Support\Str;

class ProductSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function () {

            // =====================================
            // CREATE CATEGORIES
            // =====================================

            $category = Category::updateOrCreate(
                ['slug' => 't-shirts'],
                [
                    'name' => 'T-Shirts',
                    'description' => 'Premium VTB signature T-shirts.',
                    'is_active' => true,
                ]
            );

            $categories = [
                'Hoodies',
                'Sweatshirts',
                'Trousers',
                'Accessories',
            ];

            foreach ($categories as $name) {

                Category::firstOrCreate(
                    ['slug' => Str::slug($name)],
                    [
                        'name' => $name,
                        'is_active' => true,
                    ]
                );

            }


            // =====================================
            // AVAILABLE PRODUCT COLOURS
            // =====================================

            $colors = [
                [
                    'name' => 'Pink',
                    'code' => 'PNK',
                    'hex' => '#E7A6B5',
                ],
                [
                    'name' => 'Black',
                    'code' => 'BLK',
                    'hex' => '#171717',
                ],
                [
                    'name' => 'White',
                    'code' => 'WHT',
                    'hex' => '#FFFFFF',
                ],
                [
                    'name' => 'Cream',
                    'code' => 'CRM',
                    'hex' => '#E8DFC9',
                ],
                [
                    'name' => 'Charcoal',
                    'code' => 'CHR',
                    'hex' => '#424242',
                ],
            ];


            // =====================================
            // AVAILABLE SIZES AND INITIAL STOCK
            // =====================================

            $sizes = [
                'S' => 10,
                'M' => 15,
                'L' => 15,
                'XL' => 10,
                'XXL' => 5,
            ];


            // =====================================
            // CREATE ONE PARENT PRODUCT
            // =====================================

            $product = Product::firstOrCreate(
                ['sku' => 'VTB-TEE-SIG'],
                [
                    'category_id' => $category->id,

                    'name' => 'VTB Signature Tee',

                    'slug' => 'vtb-signature-tee',

                    'description' =>
                        'Discover the VTB Signature Collection. '
                        . 'An expression of confidence, identity '
                        . 'and Victory Through Belief.',

                    'short_description' =>
                        'Signature streetwear by VTB. '
                        . 'Available in multiple colours.',

                    'price' => 25000,

                    'sale_price' => null,

                    'collection' => 'Signature Collection',

                    'material' => null,

                    'care_instructions' => null,

                    'model_3d' => null,

                    'is_featured' => true,

                    'is_new_arrival' => true,

                    'is_active' => true,

                    'meta_title' =>
                        'VTB Signature Tee | VTB',

                    'meta_description' =>
                        'Explore the VTB Signature Tee in '
                        . 'multiple colours and sizes.',
                ]
            );


            // =====================================
            // TRANSFER EXISTING PRODUCTS
            // =====================================

            foreach ($colors as $color) {

                $oldSku = 'VTB-TEE-' . $color['code'];

                $oldProduct = Product::where(
                    'sku',
                    $oldSku
                )->first();

                if (!$oldProduct) {

                    continue;

                }


                // Transfer existing variants.
                // Preserve stock, SKU and custom prices.

                $oldVariants = ProductVariant::where(
                    'product_id',
                    $oldProduct->id
                )->get();

                foreach ($oldVariants as $variant) {

                    $existingVariant = ProductVariant::where(
                        'product_id',
                        $product->id
                    )
                    ->where('color', $variant->color)
                    ->where('size', $variant->size)
                    ->first();

                    if ($existingVariant) {

                        throw new \RuntimeException(
                            'Duplicate variant detected: '
                            . $variant->sku
                            . '. No changes have been committed.'
                        );

                    }

                    $variant->update([
                        'product_id' => $product->id,
                    ]);

                }


                // Transfer existing product photographs.

                $oldImages = ProductImage::where(
                    'product_id',
                    $oldProduct->id
                )
                ->orderBy('sort_order')
                ->get();

                foreach ($oldImages as $image) {

                    $nextSortOrder = (
                        ProductImage::where(
                            'product_id',
                            $product->id
                        )->max('sort_order') ?? -1
                    ) + 1;

                    $hasPrimaryImage = ProductImage::where(
                        'product_id',
                        $product->id
                    )
                    ->where('is_primary', true)
                    ->exists();

                    $image->update([
                        'product_id' => $product->id,

                        'color' => $color['name'],

                        'sort_order' => $nextSortOrder,

                        'is_primary' =>
                            !$hasPrimaryImage &&
                            $image->is_primary,
                    ]);

                }


                // Hide the old individual colour listing.
                // Do not permanently delete it.

                $oldProduct->update([
                    'is_active' => false,
                ]);

            }


            // =====================================
            // CREATE MISSING COLOUR/SIZE VARIANTS
            // =====================================

            foreach ($colors as $color) {

                foreach ($sizes as $size => $stock) {

                    ProductVariant::firstOrCreate(
                        [
                            'product_id' => $product->id,

                            'size' => $size,

                            'color' => $color['name'],
                        ],
                        [
                            'color_hex' => $color['hex'],

                            'sku' =>
                                'VTB-TEE-'
                                . $color['code']
                                . '-'
                                . $size,

                            'stock' => $stock,

                            'low_stock_threshold' => 5,

                            'price' => null,

                            'is_active' => true,
                        ]
                    );

                }

            }


            // =====================================
            // ENSURE ONE PRIMARY IMAGE EXISTS
            // =====================================

            $hasPrimaryImage = ProductImage::where(
                'product_id',
                $product->id
            )
            ->where('is_primary', true)
            ->exists();

            if (!$hasPrimaryImage) {

                $firstImage = ProductImage::where(
                    'product_id',
                    $product->id
                )
                ->orderBy('sort_order')
                ->first();

                if ($firstImage) {

                    $firstImage->update([
                        'is_primary' => true,
                    ]);

                }

            }


            $this->command->info(
                'VTB Signature Tee created successfully.'
            );

            $this->command->info(
                'Total variants: '
                . ProductVariant::where(
                    'product_id',
                    $product->id
                )->count()
            );

        });

    }
}
