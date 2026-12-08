<?php

namespace App\Http\Controllers\Account;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\FulfillmentStatus;
use Illuminate\Http\Request;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

class CustomerOrderController extends Controller
{
    private function customer(Request $request)
    {
        $user = $request->user();

        abort_unless(
            $user && $user->role === 'customer',
            403
        );

        return $user;
    }

    public function index(Request $request)
    {
        $user = $this->customer($request);

        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'filter' => [
                'nullable',
                'in:all,active,delivered,pending,cancelled,refunded'
            ],
        ]);

        $search = trim($validated['search'] ?? '');
        $filter = $validated['filter'] ?? 'all';

        $baseQuery = Order::query()
            ->forCustomer($user->id);

        $statistics = [
            'all' => (clone $baseQuery)->count(),

            'active' => $this->applyFilter(
                clone $baseQuery,
                'active'
            )->count(),

            'delivered' => $this->applyFilter(
                clone $baseQuery,
                'delivered'
            )->count(),

            'pending' => $this->applyFilter(
                clone $baseQuery,
                'pending'
            )->count(),
        ];

        $query = $this->applyFilter(
            clone $baseQuery,
            $filter
        );

        if ($search !== '') {

            $query->where(function (Builder $query) use ($search) {

                $query->where(
                    'order_number',
                    'like',
                    '%' . $search . '%'
                )->orWhereHas(
                    'items',
                    function (Builder $items) use ($search) {

                        $items->where(
                            'product_name',
                            'like',
                            '%' . $search . '%'
                        );

                    }
                );

            });
        }

        $orders = $query
            ->with(['items', 'latestPayment'])
            ->latest('id')
            ->paginate(8)
            ->withQueryString();

        return response()
            ->view('account.orders.index', compact(
                'user',
                'orders',
                'statistics',
                'search',
                'filter'
            ))
            ->header('Cache-Control', 'private, no-store');
    }

    private function applyFilter(
        Builder $query,
        string $filter
    ): Builder {

        return match ($filter) {

            'active' => $query
                ->whereIn('status', [
                    OrderStatus::Confirmed->value,
                    OrderStatus::Processing->value,
                    OrderStatus::OnHold->value,
                ])
                ->whereNotIn('fulfillment_status', [
                    FulfillmentStatus::Delivered->value,
                    FulfillmentStatus::Returned->value,
                    FulfillmentStatus::Cancelled->value,
                ]),

            'delivered' => $query->where(
                'fulfillment_status',
                FulfillmentStatus::Delivered->value
            ),

            'pending' => $query
                ->where('status', OrderStatus::AwaitingPayment->value)
                ->where(function (Builder $query) {
                    $query->whereNull('expires_at')
                        ->orWhere('expires_at', '>', now());
                }),

            'cancelled' => $query->where(function (Builder $query) {

                $query->whereIn('status', [
                    OrderStatus::Cancelled->value,
                    OrderStatus::Expired->value,
                ])->orWhere(function (Builder $query) {

                    $query->where(
                        'status',
                        OrderStatus::AwaitingPayment->value
                    )->where('expires_at', '<=', now());

                });

            }),

            'refunded' => $query->whereIn('payment_status', [
                PaymentStatus::Refunded->value,
                PaymentStatus::PartiallyRefunded->value,
            ]),

            default => $query,
        };
    }

    private function ownedOrder(
        Request $request,
        string $order
    ): Order {

        $user = $this->customer($request);

        return Order::query()
            ->forCustomer($user->id)
            ->where('public_id', $order)
            ->firstOrFail();
    }

    public function show(Request $request, string $order)
    {
        $user = $this->customer($request);

        $order = $this->ownedOrder($request, $order);

        $order->load([
            'items',
            'shippingAddress',
            'customerTimeline',
            'latestPayment',
            'appliedPayments',
        ]);

        $timeline = $this->buildTimeline($order);

        $canDownloadReceipt = $this->canDownloadReceipt($order);

        return response()
            ->view('account.orders.show', compact(
                'user',
                'order',
                'timeline',
                'canDownloadReceipt'
            ))
            ->header('Cache-Control', 'private, no-store');
    }

  private function buildTimeline(Order $order): array
{
    $fulfillmentRanks = [
        'unfulfilled' => 0,
        'preparing' => 1,
        'packed' => 2,
        'awaiting_dispatch' => 3,
        'shipped' => 4,
        'out_for_delivery' => 5,
        'delivered' => 6,
    ];

    $currentStatus = $order->fulfillment_status->value;

    $rank = $fulfillmentRanks[$currentStatus] ?? 0;

    $fulfillmentHistory = $order->customerTimeline
        ->where('status_type', 'fulfillment')
        ->values();

    $steps = [
        [
            'key' => 'placed',
            'title' => 'Order placed',
            'description' => 'We have received your order.',
            'date' => $order->created_at,
            'complete' => true,
        ],
        [
            'key' => 'confirmed',
            'title' => 'Payment confirmed',
            'description' => 'Your payment has been verified.',
            'date' => $order->confirmed_at,
            'complete' => $order->confirmed_at !== null,
        ],
    ];

    $fulfillmentSteps = [
        [
            'key' => 'preparing',
            'title' => 'Preparing your order',
            'description' => 'Our team is preparing your selected pieces.',
            'date' => $order->processing_at,
            'rank' => 1,
        ],
        [
            'key' => 'packed',
            'title' => 'Order packed',
            'description' => 'Your items have been carefully packaged.',
            'date' => $order->packed_at,
            'rank' => 2,
        ],
        [
            'key' => 'awaiting_dispatch',
            'title' => 'Awaiting dispatch',
            'description' => 'Your package is ready for delivery arrangements.',
            'date' => null,
            'rank' => 3,
        ],
        [
            'key' => 'shipped',
            'title' => 'Shipped',
            'description' => 'Your package has been dispatched.',
            'date' => $order->shipped_at,
            'rank' => 4,
        ],
        [
            'key' => 'out_for_delivery',
            'title' => 'Out for delivery',
            'description' => 'Your package is on its way to you.',
            'date' => null,
            'rank' => 5,
        ],
        [
            'key' => 'delivered',
            'title' => 'Delivered',
            'description' => 'Your delivery has been completed.',
            'date' => $order->delivered_at,
            'rank' => 6,
        ],
    ];

    foreach ($fulfillmentSteps as $step) {

        $history = $fulfillmentHistory
            ->last(function ($event) use ($step) {

                return $event->new_status === $step['key'];

            });

        $date = $history?->created_at ?? $step['date'];

        $complete = $date !== null
            || $rank >= $step['rank'];

        /*
         * Out for delivery is optional.
         * Some couriers report delivery directly
         * without reporting this intermediate stage.
         */

        if (
            $step['key'] === 'out_for_delivery'
            && $currentStatus === 'delivered'
            && $date === null
        ) {
            continue;
        }

        /*
         * During a delivery retry, previous dispatch
         * milestones must not appear as current progress.
         */

        if (
            $currentStatus === 'awaiting_dispatch'
            && $step['rank'] > 3
        ) {
            $complete = false;
            $date = null;
        }

        if (
            $currentStatus === 'shipped'
            && $step['rank'] > 4
        ) {
            $complete = false;
            $date = null;
        }

        $steps[] = [
            'key' => $step['key'],
            'title' => $step['title'],
            'description' => $step['description'],
            'date' => $date,
            'complete' => $complete,
        ];
    }

    return $steps;
}

    private function canDownloadReceipt(Order $order): bool
    {
        return $order->confirmed_at !== null

            && $order->paid_minor > 0

            && $order->paid_minor === $order->total_minor

            && $order->appliedPayments->contains(
                function ($payment) use ($order) {

                    return $payment->verified_at !== null

                        && $payment->applied_at !== null

                        && $payment->currency === $order->currency;
                }
            );
    }

    public function receipt(Request $request, string $order)
    {
        $order = $this->ownedOrder($request, $order);

        $order->load([
            'items',
            'shippingAddress',
            'appliedPayments',
        ]);

        abort_unless(
            $this->canDownloadReceipt($order),
            404
        );

        return response()
            ->view('account.orders.receipt', compact('order'))
            ->header('Cache-Control', 'private, no-store');
    }
}