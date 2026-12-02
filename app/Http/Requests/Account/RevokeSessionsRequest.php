<?php

namespace App\Http\Requests\Account;

use Illuminate\Foundation\Http\FormRequest;

class RevokeSessionsRequest extends FormRequest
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

            'confirm' => [

                'required',

                'accepted',

            ],

            'user_id' => ['prohibited'],

            'security_version' => ['prohibited'],

        ];
    }

    public function messages(): array
    {
        return [

            'confirm.accepted' =>
                'Please confirm that you want to sign out all other devices.',

        ];
    }
}