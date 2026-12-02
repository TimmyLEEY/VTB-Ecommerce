<?php

namespace App\Http\Requests\Account;

use Illuminate\Foundation\Http\FormRequest;

class RevokeSessionRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user !== null

            && $user->isActive()

            && $user->isCustomer()

            && $user->hasVerifiedEmail();
    }

    public function rules(): array
    {
        return [

            'session_hash' => [

                'bail',

                'required',

                'string',

                'size:64',

                'regex:/\A[a-f0-9]{64}\z/',

            ],

            'user_id' => ['prohibited'],

            'security_version' => ['prohibited'],

        ];
    }

    public function messages(): array
    {
        return [

            'session_hash.required' =>
                'Please select a device to sign out.',

            'session_hash.size' =>
                'The selected session is invalid.',

            'session_hash.regex' =>
                'The selected session is invalid.',

        ];
    }
}