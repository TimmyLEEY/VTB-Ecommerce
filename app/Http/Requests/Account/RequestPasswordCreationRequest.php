<?php

namespace App\Http\Requests\Account;

use Illuminate\Foundation\Http\FormRequest;

class RequestPasswordCreationRequest extends FormRequest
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

            'user_id' => ['prohibited'],

            'email' => ['prohibited'],

            'role' => ['prohibited'],

            'security_version' => ['prohibited'],

        ];
    }
}