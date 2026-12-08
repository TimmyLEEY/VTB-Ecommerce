<?php

namespace App\Services;

use App\Enums\PaymentStatus;
use App\Models\Order;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CheckoutCartGuardService
{
    public function ensureReady(User $customer): void
    {
        $query = Order::query()

            ->where('user_id', $customer->id)

            ->where(
                'payment_status',
                PaymentStatus::Paid->value
            )

            ->whereNotNull('confirmed_at')

            ->whereNotNull('cart_snapshot')

            ->whereNull('cart_cleaned_at')

            ->orderBy('id');

        /*
         * Use a locking read during order creation
         * to avoid relying on a stale database snapshot.
         */

        if (DB::transactionLevel() > 0) {

            $query->lockForUpdate();
        }

        if ($query->first(['id'])) {

            throw ValidationException::withMessages([

                'checkout' =>
                    'Your previous order has been paid successfully. We are updating your shopping bag. Please refresh checkout shortly.',

            ]);
        }
    }
}