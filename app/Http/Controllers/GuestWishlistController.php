<?php

namespace App\Http\Controllers;

use App\Services\WishlistProductService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;

class GuestWishlistController extends Controller
{
    public function __construct(
        private readonly WishlistProductService $productService
    ) {
    }

    /**
     * Display the public wishlist page.
     */
    public function index(
        Request $request
    ): Response|RedirectResponse {

        $customer = $request->user();

        if (
            $customer &&
            $customer->isActive() &&
            $customer->isCustomer() &&
            $customer->hasVerifiedEmail()
        ) {
            return redirect()
                ->route('account.wishlist')
                ->header(
                    'Cache-Control',
                    'private, no-store, max-age=0'
                );
        }

        return response()
            ->view('wishlist', [
                'customer' => $customer,
            ])
            ->header(
                'Cache-Control',
                'private, no-store, max-age=0'
            )
            ->header(
                'X-Robots-Tag',
                'noindex, nofollow'
            );
    }

    /**
     * Retrieve live product information for guest wishlist IDs.
     */
    public function products(Request $request): JsonResponse
    {
        $validated = $request->validate([

            'product_ids' => [
                'present',
                'array',
                'list',
                'max:' . config('wishlist.maximum_items', 100),
            ],

            'product_ids.*' => [
                'bail',
                'required',
                'integer',
                'min:1',
                'distinct',
            ],

            'user_id' => ['prohibited'],

            'price' => ['prohibited'],

            'quantity' => ['prohibited'],

        ]);

        $requestedIds = collect($validated['product_ids'])
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values();

        $products = $this->productService
            ->getProducts($requestedIds->all());

        $availableIds = $products
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->values();

        $unavailableIds = $requestedIds
            ->diff($availableIds)
            ->values();

        return response()
            ->json([
                'success' => true,

                'products' => $products,

                'count' => $products->count(),

                'product_ids' => $availableIds,

                'unavailable_product_ids' => $unavailableIds,
            ])
            ->header(
                'Cache-Control',
                'private, no-store, max-age=0'
            );
    }
}