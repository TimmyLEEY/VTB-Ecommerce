<?php

namespace App\Services;

use App\Models\User;
use App\Models\Product;
use App\Models\RevokedSession;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

class WishlistService
{
    /**
     * Retrieve saved products.
     */
    public function getWishlist(
        User $user
    ): LengthAwarePaginator {

        return $user->wishlists()

            ->with([

                'product.category',

                'product.primaryImage',

                'product.images',

                'product.variants',

            ])

            ->latest('created_at')

            ->latest('id')

            ->paginate(

                (int) config(
                    'wishlist.per_page',
                    12
                )

            );
    }


    /**
     * Retrieve the wishlist counter and saved product IDs.
     */
    public function summary(User $user): array
    {
        $productIds = $user->wishlists()

            ->pluck('product_id')

            ->map(fn ($id) => (int) $id)

            ->values()

            ->all();

        return [

            'count' => count($productIds),

            'product_ids' => $productIds,

        ];
    }


    /**
     * Save a product.
     */
    public function add(
        Request $request,
        int $productId
    ): array {

        return DB::transaction(function () use (

            $request,

            $productId

        ) {

            $user = $this->lockCustomer($request);

            $existing = $user->wishlists()

                ->where('product_id', $productId)

                ->first();

            if ($existing) {

                return [

                    'saved' => true,

                    'message' =>
                        'This product is already in your wishlist.',

                    ...$this->summary($user),

                ];

            }


            $product = Product::query()

                ->with('category')

                ->whereKey($productId)

                ->first();


            if (
                !$product ||
                !$product->is_active ||
                !$product->category ||
                !$product->category->is_active
            ) {

                throw ValidationException::withMessages([

                    'product_id' =>
                        'This product is currently unavailable.',

                ]);

            }


            $maximumItems = (int) config(

                'wishlist.maximum_items',

                100

            );

            if (
                $user->wishlists()->count()
                    >= $maximumItems
            ) {

                throw ValidationException::withMessages([

                    'wishlist' =>
                        'Your wishlist is full. Remove a saved product before adding another.',

                ]);

            }


            $user->wishlists()->create([

                'product_id' => $product->id,

            ]);


            return [

                'saved' => true,

                'message' =>
                    'Added to your favourites.',

                ...$this->summary($user),

            ];

        }, 3);
    }


    /**
     * Remove a saved product.
     */
    public function remove(
        Request $request,
        int $productId
    ): array {

        return DB::transaction(function () use (

            $request,

            $productId

        ) {

            $user = $this->lockCustomer($request);

            $user->wishlists()

                ->where('product_id', $productId)

                ->delete();


            return [

                'saved' => false,

                'message' =>
                    'Removed from your favourites.',

                ...$this->summary($user),

            ];

        }, 3);
    }


    /**
     * Clear the customer's wishlist.
     */
    public function clear(Request $request): array
    {
        return DB::transaction(function () use (
            $request
        ) {

            $user = $this->lockCustomer($request);

            $user->wishlists()->delete();

            return [

                'message' =>
                    'Your wishlist has been cleared.',

                'count' => 0,

                'product_ids' => [],

            ];

        }, 3);
    }


    /**
     * Merge guest wishlist products into the customer account.
     */
    public function merge(
        Request $request,
        array $productIds
    ): array {

        return DB::transaction(function () use (

            $request,

            $productIds

        ) {

            $user = $this->lockCustomer($request);

            $maximumItems = (int) config(

                'wishlist.maximum_items',

                100

            );

            $maximumMergeItems = (int) config(

                'wishlist.maximum_merge_items',

                100

            );


            $productIds = collect($productIds)

                ->map(fn ($id) => (int) $id)

                ->filter(fn ($id) => $id > 0)

                ->unique()

                ->take($maximumMergeItems)

                ->values();


            $existingIds = $user->wishlists()

                ->pluck('product_id')

                ->map(fn ($id) => (int) $id);


            $remaining = max(

                0,

                $maximumItems - $existingIds->count()

            );


            $eligibleIds = Product::query()

                ->whereIn('id', $productIds->all())

                ->where('is_active', true)

                ->whereHas('category', function ($query) {

                    $query->where('is_active', true);

                })

                ->pluck('id')

                ->map(fn ($id) => (int) $id);


            $newIds = $productIds

                ->intersect($eligibleIds)

                ->diff($existingIds)

                ->take($remaining)

                ->values();


            foreach ($newIds as $productId) {

                $user->wishlists()->create([

                    'product_id' => $productId,

                ]);

            }


            $summary = $this->summary($user);

            $unsavedIds = $productIds

                ->diff($summary['product_ids'])

                ->values()

                ->all();


            return [

                'message' =>
                    'Your favourites have been synchronised.',

                'merged_count' => $newIds->count(),

                'unsaved_product_ids' => $unsavedIds,

                ...$summary,

            ];

        }, 3);
    }


    /**
     * Lock and revalidate the authenticated customer.
     */
    private function lockCustomer(
        Request $request
    ): User {

        abort_unless($request->user(), 401);

        $user = User::query()

            ->whereKey($request->user()->id)

            ->lockForUpdate()

            ->firstOrFail();


        abort_unless(

            $user->isActive()

            && $user->isCustomer()

            && $user->hasVerifiedEmail(),

            403

        );


        abort_unless(

            (int) $user->security_version ===

            (int) $request->session()
                ->get('security_version')

            &&

            (string) $user->id ===

            (string) $request->session()
                ->get('security_user_id'),

            401,

            'Your session has expired.'

        );


        $revoked = RevokedSession::query()

            ->where(

                'session_hash',

                hash(
                    'sha256',
                    $request->session()->getId()
                )

            )

            ->exists();


        abort_if(

            $revoked,

            401,

            'Your session has expired.'

        );


        return $user;
    }
}