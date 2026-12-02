<?php

namespace App\Services;

use Illuminate\Support\Str;

class OrderNumberService
{
    public function generate(): string
    {
        return sprintf(

            'VTB-%s-%s',

            now('Africa/Lagos')->format('Ymd'),

            strtoupper(Str::random(16))

        );
    }

    public function generatePublicId(): string
    {
        return (string) Str::uuid();
    }

    public function generateCheckoutToken(): string
    {
        return (string) Str::uuid();
    }
}