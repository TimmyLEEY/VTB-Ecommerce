<?php

namespace App\Http\Requests\Checkout;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ShippingQuoteRequest extends FormRequest
{
    /**
     * Only active and verified customers can checkout.
     */
    public function authorize(): bool
    {
        $user = $this->user();

        return $user !== null

            && $user->isActive()

            && $user->isCustomer()

            && $user->hasVerifiedEmail();
    }

    /**
     * Validate shipping quote request.
     */
    public function rules(): array
    {
        return [

            'address_id' => [

                'bail',

                'required',

                'integer',

                'min:1',

                Rule::exists(
                    'addresses',
                    'id'
                )->where(function ($query) {

                    $query->where(
                        'user_id',
                        $this->user()->id
                    );

                }),

            ],

            'shipping_rate_id' => [

                'nullable',

                'integer',

                'min:1',

            ],

            /*
            |--------------------------------------------------------------------------
            | Prohibit client-controlled financial information
            |--------------------------------------------------------------------------
            */

            'user_id' => ['prohibited'],

            'subtotal' => ['prohibited'],

            'subtotal_minor' => ['prohibited'],

            'shipping_fee' => ['prohibited'],

            'shipping_fee_minor' => ['prohibited'],

            'delivery_fee' => ['prohibited'],

            'discount' => ['prohibited'],

            'discount_minor' => ['prohibited'],

            'total' => ['prohibited'],

            'total_minor' => ['prohibited'],

            'amount' => ['prohibited'],

            'currency' => ['prohibited'],

            'shipping_mode' => ['prohibited'],

            'automatic_shipping_enabled' => ['prohibited'],

        ];
    }

    public function messages(): array
    {
        return [

            'address_id.required' =>
                'Please select a delivery address.',

            'address_id.exists' =>
                'The selected delivery address is invalid.',

            'shipping_rate_id.integer' =>
                'Please select a valid delivery method.',

        ];
    }
}