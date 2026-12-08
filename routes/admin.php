<?php

use Illuminate\Support\Facades\Route;

use App\Http\Controllers\Admin\AuthController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\SecurityController;
use App\Http\Controllers\Admin\AdministratorController;
use App\Http\Controllers\Admin\InvitationController;
use App\Http\Controllers\Admin\CategoryController;
use App\Http\Controllers\Admin\CollectionController;
use App\Http\Controllers\Admin\ProductController;
use App\Http\Controllers\Admin\InventoryController;
use App\Http\Controllers\Admin\OrderController;
use App\Http\Controllers\Admin\ShippingController;
use App\Http\Controllers\Admin\ShippingZoneController;
use App\Http\Controllers\Admin\ShippingRateController;
use App\Http\Controllers\Admin\ShipmentController;
use App\Http\Middleware\EnsureAdminHasPermission;
use App\Http\Middleware\EnsureUserIsOwner;

Route::prefix('admin')
    ->name('admin.')
    ->group(function () {

        /*
        |--------------------------------------------------------------------------
        | Guest Administrator Routes
        |--------------------------------------------------------------------------
        */

        Route::middleware('guest')->group(function () {

            Route::get('/login', [
                AuthController::class,
                'create'
            ])->name('login');

            Route::post('/login', [
                AuthController::class,
                'store'
            ])
                ->middleware('throttle:10,1,vtb-admin-login')
                ->block(30, 30)
                ->name('login.store');

            Route::get('/invitation/accept', [
                InvitationController::class,
                'create'
            ])->name('invitation.create');

            Route::post('/invitation/accept', [
                InvitationController::class,
                'store'
            ])
                ->middleware('throttle:5,1')
                ->block(30, 30)
                ->name('invitation.store');

            Route::get('/invitation/{token}', [
                InvitationController::class,
                'show'
            ])
                ->where('token', '[A-Za-z0-9]{64}')
                ->middleware('throttle:20,1')
                ->block(30, 30)
                ->name('invitation.show');
        });

        /*
        |--------------------------------------------------------------------------
        | Protected Administrator Routes
        |--------------------------------------------------------------------------
        */

        Route::middleware([
            'auth',
            'account.active',
            'admin',
        ])->group(function () {

            Route::get('/', function () {
                return redirect()->route('admin.dashboard');
            })->name('index');

            Route::get('/dashboard', [
                DashboardController::class,
                'index'
            ])->name('dashboard');

            /*
            |--------------------------------------------------------------------------
            | Account Security
            |--------------------------------------------------------------------------
            */

            Route::prefix('security')
                ->name('security.')
                ->group(function () {

                    Route::get('/', [
                        SecurityController::class,
                        'index'
                    ])->name('index');

                    Route::put('/password', [
                        SecurityController::class,
                        'updatePassword'
                    ])
                        ->middleware('throttle:10,1')
                        ->block(30, 30)
                        ->name('password.update');
                });

            /*
            |--------------------------------------------------------------------------
            | Owner Management
            |--------------------------------------------------------------------------
            */

            Route::middleware(EnsureUserIsOwner::class)
                ->group(function () {

                    Route::prefix('administrators')
                        ->name('administrators.')
                        ->group(function () {

                            Route::get('/', [
                                AdministratorController::class,
                                'index'
                            ])->name('index');

                            Route::get('/create', [
                                AdministratorController::class,
                                'create'
                            ])->name('create');

                            Route::middleware('throttle:10,1')
                                ->group(function () {

                                    Route::post('/', [
                                        AdministratorController::class,
                                        'store'
                                    ])
                                        ->block(30, 30)
                                        ->name('store');

                                    Route::put('/{user}', [
                                        AdministratorController::class,
                                        'update'
                                    ])
                                        ->whereNumber('user')
                                        ->block(30, 30)
                                        ->name('update');

                                    Route::patch('/{user}/status', [
                                        AdministratorController::class,
                                        'status'
                                    ])
                                        ->whereNumber('user')
                                        ->block(30, 30)
                                        ->name('status');

                                    Route::post('/{user}/revoke', [
                                        AdministratorController::class,
                                        'revoke'
                                    ])
                                        ->whereNumber('user')
                                        ->block(30, 30)
                                        ->name('revoke');

                                    Route::post('/invitations/{invitation}/resend', [
                                        AdministratorController::class,
                                        'resend'
                                    ])
                                        ->whereNumber('invitation')
                                        ->block(30, 30)
                                        ->name('resend');

                                    Route::delete('/invitations/{invitation}', [
                                        AdministratorController::class,
                                        'cancel'
                                    ])
                                        ->whereNumber('invitation')
                                        ->block(30, 30)
                                        ->name('cancel');
                                });

                            Route::get('/{user}/edit', [
                                AdministratorController::class,
                                'edit'
                            ])
                                ->whereNumber('user')
                                ->name('edit');
                        });

                    Route::get('/activity', [
                        AdministratorController::class,
                        'activity'
                    ])->name('activity.index');
                });

            /*
            |--------------------------------------------------------------------------
            | Categories and Collections
            |--------------------------------------------------------------------------
            */

            Route::middleware(
                EnsureAdminHasPermission::class . ':categories.manage'
            )->group(function () {

                Route::resource(
                    'categories',
                    CategoryController::class
                )->only([
                    'index',
                    'create',
                    'store',
                    'edit',
                    'update',
                ]);

                Route::resource(
                    'collections',
                    CollectionController::class
                )->only([
                    'index',
                    'create',
                    'store',
                    'edit',
                    'update',
                ]);
            });

            /*
            |--------------------------------------------------------------------------
            | Product Management
            |--------------------------------------------------------------------------
            */

            Route::middleware(
                EnsureAdminHasPermission::class . ':products.manage'
            )->group(function () {

                Route::get('/products', [
                    ProductController::class,
                    'index'
                ])->name('products.index');

                Route::get('/products/create', [
                    ProductController::class,
                    'create'
                ])->name('products.create');

                Route::get('/products/{product}/edit', [
                    ProductController::class,
                    'edit'
                ])->name('products.edit');

                Route::middleware('throttle:30,1')
                    ->group(function () {

                        Route::post('/products', [
                            ProductController::class,
                            'store'
                        ])
                            ->block(180, 10)
                            ->name('products.store');

                        Route::put('/products/{product}', [
                            ProductController::class,
                            'update'
                        ])
                            ->block(180, 10)
                            ->name('products.update');

                        Route::patch('/products/{product}/status', [
                            ProductController::class,
                            'status'
                        ])
                            ->block(30, 30)
                            ->name('products.status');
                    });
            });

            /*
            |--------------------------------------------------------------------------
            | Inventory Management
            |--------------------------------------------------------------------------
            */

            Route::prefix('inventory')
                ->name('inventory.')
                ->middleware(
                    EnsureAdminHasPermission::class . ':inventory.manage'
                )
                ->group(function () {

                    // Inventory dashboard

                    Route::get('/', [
                        InventoryController::class,
                        'index'
                    ])->name('index');

                    // Inventory movement history

                    Route::get('/movements', [
                        InventoryController::class,
                        'movements'
                    ])->name('movements');

                    // Export current inventory

                    Route::get('/export', [
                        InventoryController::class,
                        'export'
                    ])
                        ->middleware('throttle:10,1')
                        ->name('export');

                    // Individual variant inventory details

                    Route::get('/{variant}', [
                        InventoryController::class,
                        'show'
                    ])
                        ->whereNumber('variant')
                        ->name('show');

                    // Secure stock adjustments

                    Route::post('/{variant}/adjust', [
                        InventoryController::class,
                        'adjust'
                    ])
                        ->whereNumber('variant')
                        ->middleware('throttle:20,1')
                        ->block(30, 30)
                        ->name('adjust');
                });

            /*
            |--------------------------------------------------------------------------
            | Order Management
            |--------------------------------------------------------------------------
            */

            Route::prefix('orders')
                ->name('orders.')
                ->middleware(
                    EnsureAdminHasPermission::class . ':orders.manage'
                )
                ->group(function () {

                    // Orders dashboard

                    Route::get('/', [
                        OrderController::class,
                        'index'
                    ])->name('index');

                    // Export orders

                    Route::get('/export', [
                        OrderController::class,
                        'export'
                    ])
                        ->middleware('throttle:10,1')
                        ->name('export');

                    // Printable order invoice

                    Route::get('/{order}/invoice', [
                        OrderController::class,
                        'invoice'
                    ])
                        ->whereUuid('order')
                        ->middleware('throttle:30,1')
                        ->name('invoice');

                    // Individual order details

                    Route::get('/{order}', [
                        OrderController::class,
                        'show'
                    ])
                        ->whereUuid('order')
                        ->name('show');

                    // Update order fulfillment

                    Route::patch('/{order}/fulfillment', [
                        OrderController::class,
                        'updateFulfillment'
                    ])
                        ->whereUuid('order')
                        ->middleware('throttle:20,1')
                        ->block(30, 30)
                        ->name('fulfillment.update');

                    // Cancel unpaid order

                    Route::patch('/{order}/cancel', [
                        OrderController::class,
                        'cancel'
                    ])
                        ->whereUuid('order')
                        ->middleware('throttle:10,1')
                        ->block(30, 30)
                        ->name('cancel');
                });

            /*
            |--------------------------------------------------------------------------
            | Shipping & Delivery Management
            |--------------------------------------------------------------------------
            */

            Route::prefix('shipping')
                ->name('shipping.')
                ->middleware(
                    EnsureAdminHasPermission::class . ':shipping.manage'
                )
                ->group(function () {

                    /*
                    |--------------------------------------------------------------------------
                    | Shipping Dashboard
                    |--------------------------------------------------------------------------
                    */

                    Route::get('/', [
                        ShippingController::class,
                        'index'
                    ])->name('index');

                    /*
                    |--------------------------------------------------------------------------
                    | Shipping Zones and Rates
                    |--------------------------------------------------------------------------
                    */

                    Route::get('/zones', [
                        ShippingController::class,
                        'zones'
                    ])->name('zones');

                    /*
|--------------------------------------------------------------------------
| Shipment Operations
|--------------------------------------------------------------------------
*/

Route::get('/shipments/{order}', [
    ShipmentController::class,
    'show'
])
    ->whereUuid('order')
    ->name('shipments.show');

Route::patch('/shipments/{order}/tracking', [
    ShipmentController::class,
    'updateTracking'
])
    ->whereUuid('order')
    ->middleware('throttle:20,1')
    ->block(30, 30)
    ->name('shipments.tracking.update');

Route::patch('/shipments/{order}/status', [
    ShipmentController::class,
    'updateStatus'
])
    ->whereUuid('order')
    ->middleware('throttle:20,1')
    ->block(30, 30)
    ->name('shipments.status.update');

                    /*
                    |--------------------------------------------------------------------------
                    | Shipping Configuration Changes
                    |--------------------------------------------------------------------------
                    */

                    Route::middleware('throttle:30,1')
                        ->group(function () {

                            // Update shipping settings

                            Route::patch('/settings', [
                                ShippingController::class,
                                'updateSettings'
                            ])
                                ->block(30, 30)
                                ->name('settings.update');

                            /*
                            |--------------------------------------------------------------------------
                            | Shipping Zone Management
                            |--------------------------------------------------------------------------
                            */

                            // Create shipping zone

                            Route::post('/zones', [
                                ShippingZoneController::class,
                                'store'
                            ])
                                ->block(30, 30)
                                ->name('zones.store');

                            // Update shipping zone

                            Route::patch('/zones/{zone}', [
                                ShippingZoneController::class,
                                'update'
                            ])
                                ->whereNumber('zone')
                                ->block(30, 30)
                                ->name('zones.update');

                            // Activate or deactivate shipping zone

                            Route::patch('/zones/{zone}/status', [
                                ShippingZoneController::class,
                                'updateStatus'
                            ])
                                ->whereNumber('zone')
                                ->block(30, 30)
                                ->name('zones.status');

                            /*
                            |--------------------------------------------------------------------------
                            | Shipping Location Management
                            |--------------------------------------------------------------------------
                            */

                            // Add location to shipping zone

                            Route::post('/zones/{zone}/locations', [
                                ShippingZoneController::class,
                                'storeLocation'
                            ])
                                ->whereNumber('zone')
                                ->block(30, 30)
                                ->name('locations.store');

                            // Activate or deactivate location

                            Route::patch(
                                '/zones/{zone}/locations/{location}/status',
                                [
                                    ShippingZoneController::class,
                                    'updateLocationStatus'
                                ]
                            )
                                ->whereNumber('zone')
                                ->whereNumber('location')
                                ->block(30, 30)
                                ->name('locations.status');

                            /*
                            |--------------------------------------------------------------------------
                            | Shipping Rate Management
                            |--------------------------------------------------------------------------
                            */

                            // Create shipping rate

                            Route::post('/zones/{zone}/rates', [
                                ShippingRateController::class,
                                'store'
                            ])
                                ->whereNumber('zone')
                                ->block(30, 30)
                                ->name('rates.store');

                            // Update shipping rate

                            Route::patch('/zones/{zone}/rates/{rate}', [
                                ShippingRateController::class,
                                'update'
                            ])
                                ->whereNumber('zone')
                                ->whereNumber('rate')
                                ->block(30, 30)
                                ->name('rates.update');

                            // Activate or deactivate shipping rate

                            Route::patch(
                                '/zones/{zone}/rates/{rate}/status',
                                [
                                    ShippingRateController::class,
                                    'updateStatus'
                                ]
                            )
                                ->whereNumber('zone')
                                ->whereNumber('rate')
                                ->block(30, 30)
                                ->name('rates.status');
                        });
                });

            /*
            |--------------------------------------------------------------------------
            | Administrator Logout
            |--------------------------------------------------------------------------
            */

            Route::post('/logout', [
                AuthController::class,
                'destroy'
            ])
                ->block(30, 30)
                ->name('logout');
        });
    });