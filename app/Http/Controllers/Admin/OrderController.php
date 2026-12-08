<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\FulfillmentStatus;
use App\Models\Order;
use App\Models\User;
use App\Services\OrderStatusService;
use App\Services\AdminAuditService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;
use App\Services\OrderCancellationService;

class OrderController extends Controller
{
    public function __construct(
        private readonly OrderStatusService $orderStatusService,
        private readonly AdminAuditService $adminAuditService,
        private readonly OrderCancellationService $orderCancellationService
    ) {}

    /*
    |--------------------------------------------------------------------------
    | Orders Overview
    |--------------------------------------------------------------------------
    */

    public function index(Request $request): View
    {
        $filters = $this->validateFilters($request);

        $query = $this->filteredQuery($filters);

        $orders = $query
            ->with([
                'user:id,name,email',
                'shippingAddress',
            ])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString();

        /*
        |--------------------------------------------------------------------------
        | Global Order Statistics
        |--------------------------------------------------------------------------
        */

        $stats = Order::query()
            ->selectRaw(
                'COUNT(*) AS total_orders'
            )
            ->selectRaw(
                'COALESCE(SUM(CASE WHEN status = ?
                    THEN 1 ELSE 0 END), 0) AS awaiting_payment',
                [OrderStatus::AwaitingPayment->value]
            )
            ->selectRaw(
                'COALESCE(SUM(CASE WHEN payment_status = ?
                    THEN 1 ELSE 0 END), 0) AS paid_orders',
                [PaymentStatus::Paid->value]
            )
            ->selectRaw(
                'COALESCE(SUM(CASE WHEN status = ?
                    THEN 1 ELSE 0 END), 0) AS processing_orders',
                [OrderStatus::Processing->value]
            )
            ->selectRaw(
                'COALESCE(SUM(CASE WHEN fulfillment_status = ?
                    THEN 1 ELSE 0 END), 0) AS delivered_orders',
                [FulfillmentStatus::Delivered->value]
            )
            ->selectRaw(
                'COALESCE(SUM(CASE WHEN payment_status = ?
                    THEN 1 ELSE 0 END), 0) AS review_orders',
                [PaymentStatus::ReviewRequired->value]
            )
            ->first();

        return view('admin.orders.index', [
            'orders' => $orders,
            'stats' => $stats,
            'filters' => $filters,
            'orderStatuses' => OrderStatus::cases(),
            'paymentStatuses' => PaymentStatus::cases(),
            'fulfillmentStatuses' => FulfillmentStatus::cases(),
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | Individual Order Details
    |--------------------------------------------------------------------------
    */

    public function show(Order $order): View
    {
        $order->load([
            'user:id,name,email',
            'items',
            'shippingAddress',
            'billingAddress',
            'statusHistories',
            'inventoryReservations',
        ]);

        $canViewPayments = auth()->user()
            ->hasAdminPermission('payments.view');

        $payments = $canViewPayments
            ? $order->payments()
            ->select([
                'id',
                'public_id',
                'order_id',
                'reference',
                'provider',
                'environment',
                'status',
                'attempt_number',
                'currency',
                'amount_minor',
                'paid_minor',
                'refunded_minor',
                'requested_channel',
                'channel',
                'requires_review',
                'verified_at',
                'applied_at',
                'created_at',
            ])
            ->get()
            : collect();

        $availableTransitions = $this->orderStatusService
            ->availableFulfillmentTransitions($order);

        return view('admin.orders.show', [
            'order' => $order,
            'payments' => $payments,
            'canViewPayments' => $canViewPayments,
            'availableTransitions' => $availableTransitions,
            'canCancelOrder' => $this->orderCancellationService
                ->canCancel($order),
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | Update Fulfillment Status
    |--------------------------------------------------------------------------
    */

    public function updateFulfillment(
        Request $request,
        Order $order
    ): RedirectResponse {

        $validated = $request->validate([
            'fulfillment_status' => [
                'required',
                Rule::enum(FulfillmentStatus::class),
            ],

            'reason' => [
                'nullable',
                'string',
                'max:500',
            ],
        ]);

        $admin = $request->user();

        $newStatus = FulfillmentStatus::from(
            $validated['fulfillment_status']
        );

        $updatedOrder = DB::transaction(
            function () use (
                $admin,
                $order,
                $newStatus,
                $validated,
                $request
            ) {

                $actor = User::query()
                    ->whereKey($admin->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                abort_unless(
                    $actor->hasAdminPermission(
                        'orders.manage'
                    )
                        && (int) $actor->security_version
                        === (int) $admin->security_version
                        && (int) $request->session()->get(
                            'security_version'
                        ) === (int) $actor->security_version
                        && (int) $request->session()->get(
                            'security_user_id'
                        ) === (int) $actor->id,
                    403
                );

                $lockedOrder = Order::query()
                    ->whereKey($order->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                $previousStatus =
                    $lockedOrder->fulfillment_status;

                $updatedOrder = $this->orderStatusService
                    ->updateFulfillment(
                        order: $lockedOrder,
                        newStatus: $newStatus,
                        admin: $actor,
                        reason: $validated['reason'] ?? null
                    );

                /*
                 * Do not create duplicate audit records
                 * when the status has not changed.
                 */

                if (
                    $previousStatus
                    !== $updatedOrder->fulfillment_status
                ) {

                    $this->adminAuditService->record(
                        actor: $actor,

                        action: 'order.fulfillment.updated',

                        description: 'Updated fulfillment for order '
                            . $updatedOrder->order_number,

                        metadata: [
                            'order_id' => $updatedOrder->id,

                            'order_public_id' =>
                            $updatedOrder->public_id,

                            'previous_status' =>
                            $previousStatus->value,

                            'new_status' =>
                            $updatedOrder
                                ->fulfillment_status
                                ->value,
                        ]
                    );
                }

                return $updatedOrder;
            },
            3
        );

        return redirect()
            ->route(
                'admin.orders.show',
                $updatedOrder
            )
            ->with(
                'success',
                'Order fulfillment updated successfully.'
            );
    }




/*
|--------------------------------------------------------------------------
| Cancel Unpaid Order
|--------------------------------------------------------------------------
*/

public function cancel(
    Request $request,
    Order $order
): RedirectResponse {

    $validated = $request->validate([

        'cancellation_reason' => [
            'required',
            'string',
            'max:500',
        ],

        'confirm_cancellation' => [
            'required',
            'accepted',
        ],

    ]);

    $admin = $request->user();

    $cancelledOrder = DB::transaction(
        function () use (
            $request,
            $admin,
            $order,
            $validated
        ) {

            $actor = User::query()
                ->whereKey($admin->id)
                ->lockForUpdate()
                ->firstOrFail();

            abort_unless(

                $actor->hasAdminPermission(
                    'orders.manage'
                )

                && (int) $actor->security_version
                    === (int) $admin->security_version

                && (int) $request->session()->get(
                    'security_version'
                ) === (int) $actor->security_version

                && (int) $request->session()->get(
                    'security_user_id'
                ) === (int) $actor->id,

                403
            );

            return $this->orderCancellationService
                ->cancelUnpaidOrder(

                    order: $order,

                    admin: $actor,

                    reason: $validated['cancellation_reason']

                );

        },
        3
    );

    return redirect()

        ->route(
            'admin.orders.show',
            $cancelledOrder
        )

        ->with(
            'success',
            'Order cancelled successfully. Reserved inventory has been released.'
        );
}


    /*
|--------------------------------------------------------------------------
| Printable Customer Invoice
|--------------------------------------------------------------------------
*/

    public function invoice(Order $order): View
    {
        abort_unless(
            auth()->user()->hasAdminPermission('orders.manage'),
            403
        );

        abort_unless(
            $order->isPaid(),
            403,
            'An invoice is only available for fully paid orders.'
        );

        $order->load([
            'user:id,name,email',
            'items',
            'shippingAddress',
            'billingAddress',
        ]);

        return view('admin.orders.invoice', [
            'order' => $order,
        ]);
    }

    /*
|--------------------------------------------------------------------------
| Export Filtered Orders
|--------------------------------------------------------------------------
*/

    public function export(Request $request): StreamedResponse
    {
        abort_unless(
            $request->user()->hasAdminPermission('orders.manage'),
            403
        );

        $filters = $this->validateFilters($request);

        $query = $this->filteredQuery($filters)
            ->with('user:id,name,email');

        $filename = 'VTB-Orders-'
            . now()->format('Y-m-d-His')
            . '.csv';

        $this->adminAuditService->record(
            actor: $request->user(),
            action: 'orders.exported',
            description: 'Requested an order records CSV export.',
            metadata: [
                'filters' => $filters,
                'filename' => $filename,
            ]
        );

        return response()->streamDownload(
            function () use ($query) {

                $output = fopen('php://output', 'w');

                if ($output === false) {
                    throw new \RuntimeException(
                        'Unable to open CSV output stream.'
                    );
                }

                try {

                    // UTF-8 BOM for Microsoft Excel compatibility.
                    fwrite($output, "\xEF\xBB\xBF");

                    fputcsv($output, [
                        'Order Number',
                        'Customer Name',
                        'Customer Email',
                        'Order Status',
                        'Payment Status',
                        'Fulfillment Status',
                        'Currency',
                        'Item Count',
                        'Subtotal',
                        'Discount',
                        'Shipping Fee',
                        'Tax',
                        'Order Total',
                        'Amount Paid',
                        'Amount Refunded',
                        'Order Date',
                        'Payment Date',
                        'Delivery Date',
                    ], ',', '"', '');

                    foreach (
                        $query->lazyById(500) as $order
                    ) {

                        fputcsv($output, [
                            $this->safeCsvValue(
                                $order->order_number
                            ),

                            $this->safeCsvValue(
                                $order->user?->name
                            ),

                            $this->safeCsvValue(
                                $order->user?->email
                            ),

                            $order->status->label(),

                            $order->payment_status->label(),

                            $order->fulfillment_status->label(),

                            $this->safeCsvValue(
                                $order->currency
                            ),

                            $order->item_count,

                            $this->csvMoney(
                                $order->subtotal_minor
                            ),

                            $this->csvMoney(
                                $order->discount_minor
                            ),

                            $this->csvMoney(
                                $order->shipping_fee_minor
                            ),

                            $this->csvMoney(
                                $order->tax_minor
                            ),

                            $this->csvMoney(
                                $order->total_minor
                            ),

                            $this->csvMoney(
                                $order->paid_minor
                            ),

                            $this->csvMoney(
                                $order->refunded_minor
                            ),

                            $order->created_at?->format(
                                'Y-m-d H:i:s'
                            ),

                            $order->paid_at?->format(
                                'Y-m-d H:i:s'
                            ),

                            $order->delivered_at?->format(
                                'Y-m-d H:i:s'
                            ),

                        ], ',', '"', '');
                    }
                } finally {

                    fclose($output);
                }
            },
            $filename,
            [
                'Content-Type' =>
                'text/csv; charset=UTF-8',

                'Cache-Control' =>
                'private, no-store, max-age=0',

                'X-Content-Type-Options' =>
                'nosniff',
            ]
        );
    }

    /*
|--------------------------------------------------------------------------
| CSV Formula Injection Protection
|--------------------------------------------------------------------------
*/

    private function safeCsvValue(?string $value): string
    {
        $value = $value ?? '';

        if (
            preg_match(
                '/^[\s\x00-\x1F]*[=+\-@＝＋－＠]/u',
                $value
            )
            || preg_match('/^[\t\r\n]/', $value)
        ) {
            return "'" . $value;
        }

        return $value;
    }

    /*
|--------------------------------------------------------------------------
| CSV Financial Formatting
|--------------------------------------------------------------------------
*/

    private function csvMoney(int $amountMinor): string
    {
        $negative = $amountMinor < 0;

        $amountMinor = abs($amountMinor);

        return ($negative ? '-' : '')
            . intdiv($amountMinor, 100)
            . '.'
            . str_pad(
                (string) ($amountMinor % 100),
                2,
                '0',
                STR_PAD_LEFT
            );
    }

    /*
    |--------------------------------------------------------------------------
    | Validate Order Filters
    |--------------------------------------------------------------------------
    */

    private function validateFilters(
        Request $request
    ): array {

        return $request->validate([

            'search' => [
                'nullable',
                'string',
                'max:150',
            ],

            'status' => [
                'nullable',
                Rule::enum(OrderStatus::class),
            ],

            'payment_status' => [
                'nullable',
                Rule::enum(PaymentStatus::class),
            ],

            'fulfillment_status' => [
                'nullable',
                Rule::enum(FulfillmentStatus::class),
            ],

            'date_from' => [
                'nullable',
                'date_format:Y-m-d',
            ],

            'date_to' => [
                'nullable',
                'date_format:Y-m-d',
                Rule::when(
                    $request->filled('date_from'),
                    ['after_or_equal:date_from']
                ),
            ],

        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | Filtered Orders Query
    |--------------------------------------------------------------------------
    */

    private function filteredQuery(
        array $filters
    ): Builder {

        $query = Order::query();

        $search = trim(
            $filters['search'] ?? ''
        );

        if ($search !== '') {

            $escapedSearch = str_replace(
                ['!', '%', '_'],
                ['!!', '!%', '!_'],
                $search
            );

            $pattern = '%' . $escapedSearch . '%';

            $query->where(
                function (Builder $query) use ($pattern) {

                    $query
                        ->whereRaw(
                            "order_number LIKE ? ESCAPE '!'",
                            [$pattern]
                        )
                        ->orWhereRaw(
                            "public_id LIKE ? ESCAPE '!'",
                            [$pattern]
                        )
                        ->orWhereHas(
                            'user',
                            function (
                                Builder $customer
                            ) use ($pattern) {

                                $customer->where(
                                    function (
                                        Builder $customer
                                    ) use ($pattern) {

                                        $customer
                                            ->whereRaw(
                                                "name LIKE ? ESCAPE '!'",
                                                [$pattern]
                                            )
                                            ->orWhereRaw(
                                                "email LIKE ? ESCAPE '!'",
                                                [$pattern]
                                            );
                                    }
                                );
                            }
                        );
                }
            );
        }

        foreach (
            [
                'status',
                'payment_status',
                'fulfillment_status',
            ] as $column
        ) {

            if (!empty($filters[$column])) {

                $query->where(
                    $column,
                    $filters[$column]
                );
            }
        }

        if (!empty($filters['date_from'])) {

            $query->where(
                'created_at',
                '>=',
                $filters['date_from'] . ' 00:00:00'
            );
        }

        if (!empty($filters['date_to'])) {

            $exclusiveEnd = \Illuminate\Support\Carbon::parse(
                $filters['date_to']
            )->addDay()->startOfDay();

            $query->where(
                'created_at',
                '<',
                $exclusiveEnd
            );
        }

        return $query;
    }
}
