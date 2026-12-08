<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\Product;
use App\Models\Order;
use App\Models\Payment;

use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(
        Request $request
    ): View|RedirectResponse {

        $admin = $request->user();

        /*
        |--------------------------------------------------------------------------
        | Dashboard Permission
        |--------------------------------------------------------------------------
        */

        if (!$admin->hasAdminPermission('dashboard.view')) {

            return redirect()
                ->route('admin.security.index');

        }

        /*
        |--------------------------------------------------------------------------
        | Business Statistics
        |--------------------------------------------------------------------------
        */

        $totalCustomers = User::query()
            ->where('role', User::ROLE_CUSTOMER)
            ->count();

        $totalProducts = Product::query()
            ->count();

        $totalOrders = Order::query()
            ->count();

        $confirmedOrders = Order::query()
            ->whereNotNull('confirmed_at')
            ->count();

        $pendingOrders = Order::query()
            ->where('status', 'awaiting_payment')
            ->where(function ($query) {

                $query->whereNull('expires_at')
                    ->orWhere('expires_at', '>', now());

            })
            ->count();

        $deliveredOrders = Order::query()
            ->where('fulfillment_status', 'delivered')
            ->count();

        /*
        |--------------------------------------------------------------------------
        | Revenue Statistics
        |--------------------------------------------------------------------------
        */

        $payments = Payment::query()
            ->whereNotNull('applied_at')
            ->where('currency', 'NGN');

        $totalRevenue = (int) (clone $payments)
            ->sum('paid_minor');

        $todayRevenue = (int) (clone $payments)
            ->whereDate('applied_at', today())
            ->sum('paid_minor');

        /*
        |--------------------------------------------------------------------------
        | Recent Orders
        |--------------------------------------------------------------------------
        */

        $recentOrders = Order::query()
            ->latest('id')
            ->limit(8)
            ->get();

        /*
        |--------------------------------------------------------------------------
        | Seven-Day Sales Chart
        |--------------------------------------------------------------------------
        */

        $sales = [];

        $startDate = today()->subDays(6);

        $dailyRevenue = (clone $payments)
            ->where('applied_at', '>=', $startDate)
            ->where('applied_at', '<', today()->addDay())
            ->selectRaw('DATE(applied_at) as sales_date')
            ->selectRaw('SUM(paid_minor) as total')
            ->groupByRaw('DATE(applied_at)')
            ->pluck('total', 'sales_date');

        for ($day = 0; $day < 7; $day++) {

            $date = $startDate->copy()->addDays($day);

            $sales[] = [

                'label' => $date->format('D'),

                'date' => $date->format('d M'),

                'amount' => (int) (
                    $dailyRevenue[$date->format('Y-m-d')] ?? 0
                ),

            ];
        }

        /*
        |--------------------------------------------------------------------------
        | Dashboard Response
        |--------------------------------------------------------------------------
        */

        $statistics = [

            'total_revenue' => $totalRevenue,

            'today_revenue' => $todayRevenue,

            'total_orders' => $totalOrders,

            'confirmed_orders' => $confirmedOrders,

            'pending_orders' => $pendingOrders,

            'delivered_orders' => $deliveredOrders,

            'total_customers' => $totalCustomers,

            'total_products' => $totalProducts,

        ];

        return view('admin.dashboard', compact(

            'admin',

            'statistics',

            'recentOrders',

            'sales'

        ));
    }
}
