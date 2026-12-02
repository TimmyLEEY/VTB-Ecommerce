<?php

namespace App\Http\Requests\Wishlist;

use App\Models\Wishlist;
use Illuminate\Foundation\Http\FormRequest;

class StoreWishlistRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can(

            'create',

            Wishlist::class

        ) ?? false;
    }

    public function rules(): array
    {
        return [

            'product_id' => [

                'bail',

                'required',

                'integer',

                'min:1',

                'exists:products,id',

            ],

            'user_id' => ['prohibited'],

            'price' => ['prohibited'],

            'price_minor' => ['prohibited'],

            'quantity' => ['prohibited'],

        ];
    }

    public function messages(): array
    {
        return [

            'product_id.required' =>
                'Please select a product.',

            'product_id.exists' =>
                'This product is no longer available.',

        ];
    }
}