<?php

namespace App\Http\Requests\Account;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;

class UpdatePasswordRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user !== null
            && $user->isActive()
            && $user->isCustomer()
            && $user->hasVerifiedEmail()
            && $user->hasPassword();
    }

    public function rules(): array
    {
        return [

            'current_password' => [
                'bail',
                'required',
                'string',
                'max:72',
                function ($attribute, $value, $fail) {

                    if (strlen($value) > 72) {
                        $fail('The current password is invalid.');
                    }

                },
            ],

            'password' => [
                'bail',
                'required',
                'string',
                'confirmed',
                'different:current_password',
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

            'security_version' => ['prohibited'],

            'role' => ['prohibited'],

        ];
    }

    public function messages(): array
    {
        return [

            'current_password.required' =>
                'Please enter your current password.',

            'password.required' =>
                'Please enter your new password.',

            'password.confirmed' =>
                'Your new passwords do not match.',

            'password.different' =>
                'Your new password must be different from your current password.',

            'password.min' =>
                'Your new password must contain at least 12 characters.',

        ];
    }
}