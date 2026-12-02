<?php

namespace App\Http\Requests\Account;

use Illuminate\Foundation\Http\FormRequest;

class UpdateProfileRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user
            && $user->isActive()
            && $user->isCustomer()
            && $user->hasVerifiedEmail();
    }

    protected function prepareForValidation(): void
    {
        $name = $this->input('name');
        $phone = $this->input('phone');

        $this->merge([
            'name' => is_string($name)
                ? trim($name)
                : $name,

            'phone' => is_string($phone)
                ? trim($phone)
                : $phone,
        ]);
    }

    public function rules(): array
    {
        return [
            'name' => [
                'bail',
                'required',
                'string',
                'min:2',
                'max:100',
                'not_regex:/[\x00-\x1F\x7F]/',
            ],

            'phone' => [
                'bail',
                'nullable',
                'string',
                'max:16',
                'regex:/^\+[1-9][0-9]{6,14}$/',
            ],

            'email' => ['prohibited'],

            'role' => ['prohibited'],

            'is_active' => ['prohibited'],

            'email_verified_at' => ['prohibited'],

            'phone_verified_at' => ['prohibited'],

            'google_id' => ['prohibited'],

            'password' => ['prohibited'],

            'user_id' => ['prohibited'],
        ];
    }

    public function messages(): array
    {
        return [
            'name.required' =>
                'Please enter your full name.',

            'name.min' =>
                'Your name must contain at least 2 characters.',

            'name.max' =>
                'Your name cannot exceed 100 characters.',

            'name.not_regex' =>
                'Please enter a valid name.',

            'phone.regex' =>
                'Enter your phone number in international format, for example +2348012345678.',

            'email.prohibited' =>
                'Your email address cannot be changed here.',
        ];
    }
}