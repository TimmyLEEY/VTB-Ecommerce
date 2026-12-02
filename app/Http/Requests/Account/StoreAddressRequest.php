<?php

namespace App\Http\Requests\Account;

use App\Models\Address;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreAddressRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can(
            'create',
            Address::class
        ) ?? false;
    }

    protected function prepareForValidation(): void
    {
        $fields = [
            'label',
            'recipient_name',
            'phone',
            'country_code',
            'state',
            'city',
            'address_line_1',
            'address_line_2',
            'postal_code',
            'landmark',
        ];

        $normalized = [];

        foreach ($fields as $field) {

            $value = $this->input($field);

            if (!is_string($value)) {
                continue;
            }

            $value = trim($value);

            if ($field === 'country_code') {
                $value = strtoupper($value);
            }

            if ($field === 'phone') {
                $value = preg_replace(
                    '/[\s\-()]+/',
                    '',
                    $value
                );
            }

            $normalized[$field] = $value === ''
                ? null
                : $value;
        }

        $this->merge($normalized);
    }

    public function rules(): array
    {
        return [

            'label' => [
                'bail',
                'required',
                'string',
                'max:50',
            ],

            'recipient_name' => [
                'bail',
                'required',
                'string',
                'min:2',
                'max:100',
            ],

            'phone' => [
                'bail',
                'required',
                'string',
                'max:16',
                'regex:/^\+[1-9][0-9]{6,14}$/',
            ],

            'country_code' => [
                'bail',
                'required',
                'string',
                'size:2',
                Rule::in(
                    array_keys(
                        config('shipping.countries', [])
                    )
                ),
            ],

            'state' => [
                'bail',
                'nullable',
                'required_if:country_code,NG,US,CA,AU',
                'string',
                'max:100',
            ],

            'city' => [
                'bail',
                'required',
                'string',
                'max:100',
            ],

            'address_line_1' => [
                'bail',
                'required',
                'string',
                'min:3',
                'max:255',
            ],

            'address_line_2' => [
                'nullable',
                'string',
                'max:255',
            ],

            'postal_code' => [
                'nullable',
                'string',
                'max:20',
            ],

            'landmark' => [
                'nullable',
                'string',
                'max:255',
            ],

            'make_default' => [
                'sometimes',
                'boolean',
            ],

            'user_id' => [
                'prohibited',
            ],

            'is_default' => [
                'prohibited',
            ],

            'default_owner_id' => [
                'prohibited',
            ],

        ];
    }

    public function messages(): array
    {
        return [

            'label.required' =>
                'Give this address a name, such as Home or Office.',

            'recipient_name.required' =>
                'Please enter the recipient’s full name.',

            'phone.required' =>
                'A delivery contact number is required.',

            'phone.regex' =>
                'Enter a valid international phone number, such as +2348012345678.',

            'country_code.in' =>
                'Please select an available country.',

            'state.required_if' =>
                'Please enter your state or region.',

            'city.required' =>
                'Please enter your city or town.',

            'address_line_1.required' =>
                'Please enter your street address.',

        ];
    }
}