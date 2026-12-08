<?php

namespace App\Http\Controllers;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\User;
use App\Services\OrderService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Http\RedirectResponse;

class PaymentProcessingController extends Controller
{
    public function __construct(
        private readonly OrderService $orderService
    ) {}

    public function show(
        Request $request,
        string $order
    ): Response|RedirectResponse {

        $user = $request->user();

        abort_unless(
            $user instanceof User
            && $user->isCustomer()
            && $user->isActive()
            && $user->hasVerifiedEmail(),
            403
        );

        $customerOrder = Order::query()
            ->where('user_id', $user->id)
            ->where('public_id', $order)
            ->firstOrFail();

        $this->orderService
            ->resolveExpiredOrders($user);

        $customerOrder->refresh();

        if ($customerOrder->isPaid()) {

            return redirect()->route(
                'checkout.confirmation',
                $customerOrder->public_id
            )->header(
                'Cache-Control',
                'no-store'
            );
        }

        $payment = $customerOrder->payments()
            ->where('user_id', $user->id)
            ->orderByDesc('attempt_number')
            ->first();

        if (!$payment) {

            if (
                in_array(
                    $customerOrder->status,
                    [
                        OrderStatus::Expired,
                        OrderStatus::Cancelled,
                    ],
                    true
                )
            ) {

                return redirect()->route(
                    'checkout.index'
                )->with(
                    'status',
                    'Your previous reservation has ended. Please start a new checkout.'
                );
            }

            return redirect()->route(
                'checkout.payment',
                $customerOrder->public_id
            );
        }

        return response()->view(
            'checkout.processing',
            [
                'order' => $customerOrder,
                'payment' => $payment,
            ]
        )->header(
            'Cache-Control',
            'no-store, private'
        );
    }
}