<?php

namespace App\Http\Controllers\Account;

use App\Http\Controllers\Controller;
use App\Http\Requests\Wishlist\StoreWishlistRequest;
use App\Models\Wishlist;
use App\Services\WishlistService;
use App\Services\WishlistProductService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

class WishlistController extends Controller
{
    public function __construct(
        private readonly WishlistService $wishlistService,
        private readonly WishlistProductService $productService
    ) {
    }

    /**
     * Display the customer wishlist.
     */
    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', Wishlist::class);

        $user = $request->user();

        $wishlists = $this->wishlistService
            ->getWishlist($user);

        $wishlistSummary = $this->wishlistService
            ->summary($user);

        $items = $wishlists->getCollection()
            ->map(function (Wishlist $wishlist) {

                $product = $wishlist->product;

                if (
                    !$product ||
                    !$product->is_active ||
                    !$product->category?->is_active
                ) {

                    return $this->unavailableProduct(
                        $wishlist->product_id
                    );

                }

                return $this->productService
                    ->formatProduct($product);

            })
            ->values();

        return response()
            ->view('account.wishlist', [

                'user' => $user,

                'wishlists' => $wishlists,

                'wishlistSummary' => $wishlistSummary,

                'items' => $items,

            ])
            ->header(
                'Cache-Control',
                'private, no-store, max-age=0'
            )
            ->header(
                'Referrer-Policy',
                'no-referrer'
            );
    }

    /**
     * Retrieve the customer's wishlist summary.
     */
    public function summary(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Wishlist::class);

        return $this->json(
            $this->wishlistService->summary(
                $request->user()
            )
        );
    }

    /**
     * Save a product.
     */
    public function store(
        StoreWishlistRequest $request
    ): JsonResponse {

        $validated = $request->validated();

        return $this->json(
            $this->wishlistService->add(
                $request,
                (int) $validated['product_id']
            )
        );
    }

    /**
     * Remove a saved product.
     */
    public function destroy(
        Request $request,
        int $productId
    ): JsonResponse {

        Gate::authorize('viewAny', Wishlist::class);

        return $this->json(
            $this->wishlistService->remove(
                $request,
                $productId
            )
        );
    }

    /**
     * Clear the customer's wishlist.
     */
    public function clear(Request $request): JsonResponse
    {
        Gate::authorize('deleteAny', Wishlist::class);

        return $this->json(
            $this->wishlistService->clear($request)
        );
    }

    /**
     * Merge guest wishlist products.
     */
    public function merge(Request $request): JsonResponse
    {
        Gate::authorize('create', Wishlist::class);

        $validated = $request->validate([

            'product_ids' => [

                'present',

                'array',

                'list',

                'max:' . config(
                    'wishlist.maximum_merge_items',
                    100
                ),

            ],

            'product_ids.*' => [

                'bail',

                'required',

                'integer',

                'min:1',

                'distinct',

            ],

            'user_id' => ['prohibited'],

        ]);

        return $this->json(
            $this->wishlistService->merge(
                $request,
                $validated['product_ids']
            )
        );
    }

    /**
     * Retain unavailable products without exposing
     * unpublished catalogue information.
     */
    private function unavailableProduct(int $id): array
    {
        return [

            'id' => $id,

            'name' => 'Unavailable product',

            'slug' => null,

            'category' => null,

            'collection' => 'VTB Collection',

            'image' => null,

            'image_alt' => 'Unavailable product',

            'price' => null,

            'maximum_price' => null,

            'has_price_range' => false,

            'price_formatted' => 'Price unavailable',

            'original_price_formatted' => null,

            'is_on_sale' => false,

            'discount_percentage' => 0,

            'is_new_arrival' => false,

            'in_stock' => false,

            'stock_label' => 'No longer available',

            'colors' => [],

            'sizes' => [],

            'url' => null,

        ];
    }

    /**
     * Return a private wishlist response.
     */
    private function json(array $data): JsonResponse
    {
        return response()
            ->json([

                'success' => true,

                ...$data,

            ])
            ->header(
                'Cache-Control',
                'private, no-store, max-age=0'
            );
    }
}