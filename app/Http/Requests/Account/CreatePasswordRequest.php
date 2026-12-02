<?php

namespace App\Http\Requests\Account;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;

class CreatePasswordRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user !== null
            && $user->isActive()
            && $user->isCustomer()
            && $user->hasVerifiedEmail()
            && $user->hasGoogleAccount()
            && !$user->hasPassword();
    }

    public function rules(): array
    {
        return [

            'token' => [

                'bail',

                'required',

                'string',

                'size:64',

                'regex:/^[a-f0-9]{64}$/',

            ],

            'password' => [

                'bail',

                'required',

                'string',

                'confirmed',

                'max:72',

                Password::min(12)
                    ->letters()
                    ->numbers(),

                function ($attribute, $value, $fail) {

                    if (strlen($value) > 72) {

                        $fail(
                            'The password must not exceed 72 bytes.'
                        );

                    }

                },

            ],

            'user_id' => ['prohibited'],

            'email' => ['prohibited'],

            'role' => ['prohibited'],

            'security_version' => ['prohibited'],

        ];
    }

    public function messages(): array
    {
        return [

            'token.required' =>
                'Your verification link is missing.',

            'token.size' =>
                'Your verification link is invalid.',

            'token.regex' =>
                'Your verification link is invalid.',

            'password.required' =>
                'Please enter your new password.',

            'password.confirmed' =>
                'Your passwords do not match.',

        ];
    }
}