<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\Payment;
use App\Models\User;
use App\Services\PaymentReferenceService;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;

class PaymentCallbackController extends Controller
{
    public function __construct(
        private readonly PaymentReferenceService $referenceService
    ) {}

    public function __invoke(
        Request $request
    ): RedirectResponse {

        $user = $request->user();

        abort_unless(
            $user instanceof User
            && $user->isCustomer()
            && $user->isActive()
            && $user->hasVerifiedEmail(),
            403
        );

        $reference = $request->query('reference');

        $transactionReference = $request->query('trxref');

        /*
         * Reject conflicting transaction references.
         */

        if (
            $reference !== null
            && $transactionReference !== null
        ) {

            abort_unless(
                is_string($reference)
                && is_string($transactionReference)
                && hash_equals(
                    $reference,
                    $transactionReference
                ),
                400
            );
        }

        $reference = $reference
            ?? $transactionReference;

        /*
         * Validate the payment reference.
         */

        abort_unless(
            is_string($reference)
            && $this->referenceService
                ->isValidReference($reference),
            404
        );

        /*
         * Only retrieve payments belonging to
         * the authenticated customer.
         */

        $payment = Payment::query()

            ->where('user_id', $user->id)

            ->where('provider', 'paystack')

            ->where('reference', $reference)

            ->firstOrFail();

        /*
         * Independently validate order ownership.
         */

        $order = Order::query()

            ->where('user_id', $user->id)

            ->whereKey($payment->order_id)

            ->firstOrFail();

        /*
         * Already confirmed orders do not require
         * another browser verification.
         */

        if ($order->isPaid()) {

            return redirect()->route(

                'checkout.confirmation',

                $order->public_id

            )->header(
                'Cache-Control',
                'no-store, private'
            );
        }

        /*
         * A Paystack callback is not proof of payment.
         *
         * Redirect to the processing page where
         * independent verification will take place.
         */

        return redirect()->route(

            'checkout.processing',

            $order->public_id

        )->header(
            'Cache-Control',
            'no-store, private'
        );
    }
}