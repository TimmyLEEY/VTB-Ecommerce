<?php

namespace App\Http\Controllers;

use App\Services\CartService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CartController extends Controller
{
    public function __construct(
        private CartService $cartService
    ) {}


    /*
    |--------------------------------------------------------------------------
    | Display Shopping Bag
    |--------------------------------------------------------------------------
    */

    public function index(): View
    {
        return view('cart.index', [
            'cart' => $this->cartService->summary(),
        ]);
    }


    /*
    |--------------------------------------------------------------------------
    | Retrieve Shopping Bag Summary
    |--------------------------------------------------------------------------
    */

    public function summary(): JsonResponse
    {
        return response()->json([
            'success' => true,
            'cart' => $this->cartService->summary(),
        ])->header(
            'Cache-Control',
            'private, no-store'
        );
    }


    /*
    |--------------------------------------------------------------------------
    | Add Product To Shopping Bag
    |--------------------------------------------------------------------------
    */

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([

            'product_variant_id' => [
                'required',
                'integer',
                'min:1',
            ],

            'quantity' => [
                'required',
                'integer',
                'min:1',
                'max:100',
            ],

        ]);

        $cart = $this->cartService->add(
            (int) $validated['product_variant_id'],
            (int) $validated['quantity']
        );

        return response()->json([

            'success' => true,

            'message' =>
                'Product added to your shopping bag.',

            'cart' => $cart,

        ])->header(
            'Cache-Control',
            'private, no-store'
        );
    }


    /*
    |--------------------------------------------------------------------------
    | Update Shopping Bag Item
    |--------------------------------------------------------------------------
    */

    public function update(
        Request $request,
        int $item
    ): JsonResponse
    {
        $validated = $request->validate([

            'quantity' => [
                'required',
                'integer',
                'min:1',
                'max:100',
            ],

        ]);

        $cart = $this->cartService->update(
            $item,
            (int) $validated['quantity']
        );

        return response()->json([

            'success' => true,

            'message' =>
                'Your shopping bag has been updated.',

            'cart' => $cart,

        ])->header(
            'Cache-Control',
            'private, no-store'
        );
    }


    /*
    |--------------------------------------------------------------------------
    | Remove Shopping Bag Item
    |--------------------------------------------------------------------------
    */

    public function destroy(int $item): JsonResponse
    {
        $cart = $this->cartService->remove($item);

        return response()->json([

            'success' => true,

            'message' =>
                'Product removed from your shopping bag.',

            'cart' => $cart,

        ])->header(
            'Cache-Control',
            'private, no-store'
        );
    }


    /*
    |--------------------------------------------------------------------------
    | Clear Shopping Bag
    |--------------------------------------------------------------------------
    */

    public function clear(): JsonResponse
    {
        $cart = $this->cartService->clear();

        return response()->json([

            'success' => true,

            'message' =>
                'Your shopping bag has been cleared.',

            'cart' => $cart,

        ])->header(
            'Cache-Control',
            'private, no-store'
        );
    }
}
