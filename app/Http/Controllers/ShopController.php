<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\Category;
use App\Models\ProductVariant;
use Illuminate\Http\Request;

class ShopController extends Controller
{
    // =========================================
    // PRODUCT CATALOGUE
    // =========================================

    public function index(Request $request)
    {
        $request->validate([
            'search' => 'nullable|string|max:100',
            'category' => 'nullable|string|max:100',
            'color' => 'nullable|string|max:50',
            'size' => 'nullable|string|max:30',
            'min_price' => 'nullable|numeric|min:0',
            'max_price' => 'nullable|numeric|min:0',
            'sort' => 'nullable|in:latest,price_low,price_high,name,featured',
        ]);

        // Validate the selected price range.

        if (
            $request->filled('min_price') &&
            $request->filled('max_price') &&
            $request->min_price > $request->max_price
        ) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'max_price' =>
                    'Maximum price must be greater than or equal to minimum price.',
            ]);
        }


        // =====================================
        // EFFECTIVE PRODUCT PRICE
        // =====================================

        $basePriceExpression = '
            CASE
                WHEN products.sale_price IS NOT NULL
                AND products.sale_price >= 0
                AND products.sale_price < products.price
                THEN products.sale_price
                ELSE products.price
            END
        ';

        $variantPriceExpression = "
            COALESCE(
                product_variants.price,
                ({$basePriceExpression})
            )
        ";


        // =====================================
        // BASE PRODUCT QUERY
        // =====================================

        $query = Product::active()

            ->whereHas('category', function ($q) {

                $q->active();

            })

            ->with([
                'category',
                'images',
                'primaryImage',

                'variants' => function ($q) {

                    $q->active()
                        ->orderBy('id');

                }
            ]);


        // =====================================
        // SEARCH PRODUCTS
        // =====================================

        if ($request->filled('search')) {

            $search = trim($request->search);

            $query->where(function ($q) use ($search) {

                $q->where(
                    'name',
                    'like',
                    "%{$search}%"
                )

                ->orWhere(
                    'description',
                    'like',
                    "%{$search}%"
                )

                ->orWhere(
                    'sku',
                    'like',
                    "%{$search}%"
                )

                ->orWhere(
                    'collection',
                    'like',
                    "%{$search}%"
                )

                ->orWhereHas(
                    'variants',
                    function ($variant) use ($search) {

                        $variant->active()

                            ->where(function ($q) use ($search) {

                                $q->where(
                                    'sku',
                                    'like',
                                    "%{$search}%"
                                )

                                ->orWhere(
                                    'color',
                                    'like',
                                    "%{$search}%"
                                );

                            });

                    }
                );

            });

        }


        // =====================================
        // CATEGORY FILTER
        // =====================================

        if ($request->filled('category')) {

            $query->whereHas(
                'category',
                function ($q) use ($request) {

                    $q->where(
                        'slug',
                        $request->category
                    );

                }
            );

        }


        // =====================================
        // RESERVATION-AWARE VARIANT FILTERS
        // =====================================

        $matchingVariants = function ($q) use (
            $request,
            $variantPriceExpression
        ) {

            /*
            |--------------------------------------------------------------------------
            | Available Stock
            |--------------------------------------------------------------------------
            |
            | The available() scope now checks:
            |
            | is_active = true
            | stock > reserved_stock
            |
            */

            $q->available();

            if ($request->filled('color')) {

                $q->where(
                    'color',
                    $request->color
                );

            }

            if ($request->filled('size')) {

                $q->where(
                    'size',
                    $request->size
                );

            }

            if ($request->filled('min_price')) {

                $q->whereRaw(
                    "({$variantPriceExpression}) >= ?",
                    [$request->min_price]
                );

            }

            if ($request->filled('max_price')) {

                $q->whereRaw(
                    "({$variantPriceExpression}) <= ?",
                    [$request->max_price]
                );

            }

        };


        // All filters must match the same available variant.

        if (
            $request->filled('color') ||
            $request->filled('size') ||
            $request->filled('min_price') ||
            $request->filled('max_price')
        ) {

            $query->whereHas(
                'variants',
                $matchingVariants
            );

        }


        // =====================================
        // DYNAMIC PRODUCT PRICE SORTING
        // =====================================

        $minimumVariantPrice = ProductVariant::query()

            ->selectRaw(
                "MIN({$variantPriceExpression})"
            )

            ->whereColumn(
                'product_variants.product_id',
                'products.id'
            );

        $matchingVariants($minimumVariantPrice);

        $query->select('products.*')

            ->selectSub(
                $minimumVariantPrice,
                'catalogue_price'
            );


        // =====================================
        // PRODUCT SORTING
        // =====================================

        switch ($request->get('sort', 'latest')) {

            case 'price_low':

                $query->orderByRaw(
                    'catalogue_price IS NULL ASC'
                )

                ->orderBy(
                    'catalogue_price',
                    'asc'
                );

                break;


            case 'price_high':

                $query->orderByRaw(
                    'catalogue_price IS NULL ASC'
                )

                ->orderBy(
                    'catalogue_price',
                    'desc'
                );

                break;


            case 'name':

                $query->orderBy(
                    'products.name',
                    'asc'
                );

                break;


            case 'featured':

                $query->orderByDesc('is_featured')

                    ->latest('products.created_at');

                break;


            default:

                $query->latest('products.created_at');

                break;

        }


        // =====================================
        // PRODUCT PAGINATION
        // =====================================

        $products = $query

            ->orderBy('products.id')

            ->paginate(12)

            ->withQueryString();


        // =====================================
        // ACTIVE CATEGORIES
        // =====================================

        $categories = Category::active()

            ->withCount([
                'products' => function ($q) {

                    $q->active();

                }
            ])

            ->orderBy('name')

            ->get();


        // =====================================
        // AVAILABLE PRODUCT COLOURS
        // =====================================

        $colors = ProductVariant::available()

            ->whereHas('product', function ($q) {

                $q->active()

                    ->whereHas(
                        'category',
                        function ($category) {

                            $category->active();

                        }
                    );

            })

            ->select('color', 'color_hex')

            ->distinct()

            ->orderBy('color')

            ->get()

            ->unique('color')

            ->values();


        // =====================================
        // AVAILABLE PRODUCT SIZES
        // =====================================

        $sizes = ProductVariant::available()

            ->whereHas('product', function ($q) {

                $q->active()

                    ->whereHas(
                        'category',
                        function ($category) {

                            $category->active();

                        }
                    );

            })

            ->pluck('size')

            ->unique()

            ->values();


        return view('shop.index', compact(
            'products',
            'categories',
            'colors',
            'sizes'
        ));

    }


    // =========================================
    // INDIVIDUAL PRODUCT DETAILS
    // =========================================

    public function show(
        Request $request,
        Product $product
    ) {

        // Prevent access to unpublished products.

        abort_unless(
            $product->is_active &&
            $product->category?->is_active,
            404
        );


        // =====================================
        // LOAD PRODUCT INFORMATION
        // =====================================

        $product->load([
            'category',
            'images',
            'primaryImage',

            'variants' => function ($q) {

                $q->active()
                    ->orderBy('id');

            }
        ]);


        // =====================================
        // ALL ACTIVE PRODUCT COLOURS
        // =====================================

        /*
        |--------------------------------------------------------------------------
        | Preserve Unavailable Colours
        |--------------------------------------------------------------------------
        |
        | Customers can still view a colour even when
        | every size of that colour is unavailable.
        |
        | The frontend will disable purchasing.
        |
        */

        $availableColors = $product->variants

            ->pluck('color')

            ->unique()

            ->values();


        // =====================================
        // PURCHASABLE PRODUCT VARIANTS
        // =====================================

        $purchasableVariants = $product->variants

            ->filter(function ($variant) {

                return $variant->available_stock > 0;

            })

            ->values();


        // =====================================
        // PURCHASABLE PRODUCT COLOURS
        // =====================================

        $purchasableColors = $purchasableVariants

            ->pluck('color')

            ->unique()

            ->values();


        // =====================================
        // PRESELECT CUSTOMER'S CHOSEN COLOUR
        // =====================================

        $requestedColor = $request->query('color');

        $selectedColor = null;

        if (is_string($requestedColor)) {

            $selectedColor = $availableColors

                ->first(function ($color) use (
                    $requestedColor
                ) {

                    return strcasecmp(
                        $color,
                        $requestedColor
                    ) === 0;

                });

        }


        // =====================================
        // DEFAULT PRODUCT COLOUR
        // =====================================

        if (!$selectedColor) {

            $primaryColor =
                $product->primaryImage?->color;

            $primaryColorAvailable =
                $purchasableVariants->contains(

                    function ($variant) use (
                        $primaryColor
                    ) {

                        return
                            $primaryColor !== null &&

                            strcasecmp(
                                $variant->color,
                                $primaryColor
                            ) === 0;

                    }

                );


            if ($primaryColorAvailable) {

                $selectedColor = $purchasableColors

                    ->first(function ($color) use (
                        $primaryColor
                    ) {

                        return strcasecmp(
                            $color,
                            $primaryColor
                        ) === 0;

                    });

            } else {

                $selectedColor =

                    $purchasableVariants->first()?->color

                    ?? $availableColors->first();

            }

        }


        // =====================================
        // SELECTED COLOUR PHOTOGRAPHS
        // =====================================

       // =========================================
// SELECTED COLOUR PHOTOGRAPHS
// =========================================

$allImages = $product->images
    ->sortBy('sort_order')
    ->values();

// General photographs without an assigned colour.

$generalImages = $allImages
    ->filter(function ($image) {

        return blank($image->color);

    })
    ->values();

// Retrieve photographs for the selected colour.

if (filled($selectedColor)) {

    $colorImages = $allImages
        ->filter(function ($image) use ($selectedColor) {

            return filled($image->color) &&
                strcasecmp(
                    trim($image->color),
                    trim($selectedColor)
                ) === 0;

        })
        ->values();

    // Prioritize colour-specific photographs.
    // Fall back to general product photographs.

    $selectedImages = $colorImages->isNotEmpty()
        ? $colorImages
        : $generalImages;

} else {

    // No colour selected.

    $selectedImages = $allImages;

}


        // =====================================
        // SELECTED COLOUR VARIANTS
        // =====================================

        $selectedVariants = $product->variants

            ->filter(function ($variant) use (
                $selectedColor
            ) {

                return $selectedColor !== null &&

                    strcasecmp(
                        $variant->color,
                        $selectedColor
                    ) === 0;

            })

            ->values();


        // =====================================
        // COLOUR INVENTORY SUMMARY
        // =====================================

        $colorAvailability = $product->variants

            ->groupBy('color')

            ->map(function ($variants) {

                $availableStock = (int) $variants

                    ->sum(function ($variant) {

                        return $variant->available_stock;

                    });

                return [

                    'available_stock' =>
                        $availableStock,

                    'in_stock' =>
                        $availableStock > 0,

                    'available_sizes' => $variants

                        ->filter(function ($variant) {

                            return
                                $variant->available_stock > 0;

                        })

                        ->pluck('size')

                        ->unique()

                        ->values()

                        ->all(),

                ];

            });


        // =====================================
        // SELECTED COLOUR AVAILABILITY
        // =====================================

        $selectedColorAvailableStock =
            (int) $selectedVariants->sum(

                function ($variant) {

                    return $variant->available_stock;

                }

            );

        $selectedColorInStock =
            $selectedColorAvailableStock > 0;


        // =====================================
        // SMART PRODUCT RECOMMENDATIONS
        // =====================================

        $relatedProducts = Product::active()

            // Never recommend the current product.

            ->where(
                'products.id',
                '!=',
                $product->id
            )


            // Only recommend published categories.

            ->whereHas('category', function ($q) {

                $q->active();

            })


            // Only recommend purchasable products.

            ->whereHas('variants', function ($q) {

                $q->available();

            })


            // Load everything needed by product cards.

            ->with([
                'category',
                'primaryImage',
                'images',

                'variants' => function ($q) {

                    $q->active()
                        ->orderBy('id');

                }
            ])


            // Prioritize the same category.

            ->orderByRaw(
                '
                CASE
                    WHEN category_id = ?
                    THEN 0
                    ELSE 1
                END
                ',
                [$product->category_id]
            )


            // Prioritize the same collection.

            ->when(
                filled($product->collection),

                function ($query) use ($product) {

                    $query->orderByRaw(
                        '
                        CASE
                            WHEN collection = ?
                            THEN 0
                            ELSE 1
                        END
                        ',
                        [$product->collection]
                    );

                }
            )


            // Prioritize featured products.

            ->orderByDesc('is_featured')


            // Include recently published products.

            ->latest('products.created_at')


            // Consistent ordering.

            ->orderByDesc('products.id')


            // Display a maximum of four products.

            ->limit(4)

            ->get();


        // =====================================
        // RETURN PRODUCT DETAILS PAGE
        // =====================================

        return view('shop.show', compact(
            'product',
            'relatedProducts',
            'availableColors',
            'selectedColor',
            'selectedImages',
            'selectedVariants',
            'purchasableVariants',
            'purchasableColors',
            'colorAvailability',
            'selectedColorAvailableStock',
            'selectedColorInStock'
        ));

    }

}