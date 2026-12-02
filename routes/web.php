<?php

use Illuminate\Support\Facades\Route;

use App\Http\Controllers\ShopController;
use App\Http\Controllers\CartController;
use App\Http\Controllers\AccountController;
use App\Http\Controllers\GuestWishlistController;

use App\Http\Controllers\Account\ProfileController;
use App\Http\Controllers\Account\AddressController;
use App\Http\Controllers\Account\SecurityController;
use App\Http\Controllers\Account\SessionController;
use App\Http\Controllers\Account\WishlistController;

use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\GoogleController;
use App\Http\Controllers\Auth\EmailVerificationController;
use App\Http\Controllers\Auth\ForgotPasswordController;
use App\Http\Controllers\Auth\ResetPasswordController;


/*
|--------------------------------------------------------------------------
| Public Storefront
|--------------------------------------------------------------------------
*/

Route::middleware('account.active')->group(function () {

    Route::view('/', 'home')
        ->name('home');

    Route::get('/shop', [
        ShopController::class,
        'index'
    ])->name('shop.index');

    Route::get('/shop/{product:slug}', [
        ShopController::class,
        'show'
    ])->name('shop.show');

});


/*
|--------------------------------------------------------------------------
| Shopping Bag
|--------------------------------------------------------------------------
*/

Route::prefix('cart')
    ->name('cart.')
    ->middleware('account.active')
    ->group(function () {

        Route::get('/', [
            CartController::class,
            'index'
        ])
            ->name('index')
            ->block(10, 10);


        Route::get('/summary', [
            CartController::class,
            'summary'
        ])
            ->name('summary')
            ->middleware('throttle:120,1')
            ->block(10, 10);


        Route::post('/items', [
            CartController::class,
            'store'
        ])
            ->name('store')
            ->middleware('throttle:60,1')
            ->block(10, 10);


        Route::patch('/items/{item}', [
            CartController::class,
            'update'
        ])
            ->whereNumber('item')
            ->name('update')
            ->middleware('throttle:60,1')
            ->block(10, 10);


        Route::delete('/items/{item}', [
            CartController::class,
            'destroy'
        ])
            ->whereNumber('item')
            ->name('destroy')
            ->middleware('throttle:60,1')
            ->block(10, 10);


        Route::delete('/clear', [
            CartController::class,
            'clear'
        ])
            ->name('clear')
            ->middleware('throttle:10,1')
            ->block(10, 10);

    });


/*
|--------------------------------------------------------------------------
| Guest Authentication
|--------------------------------------------------------------------------
*/

Route::middleware('guest')->group(function () {

    /*
    |--------------------------------------------------------------------------
    | Registration
    |--------------------------------------------------------------------------
    */

    Route::get('/register', [
        RegisterController::class,
        'create'
    ])->name('register');


    Route::post('/register', [
        RegisterController::class,
        'store'
    ])
        ->name('register.store')
        ->middleware('throttle:5,1')
        ->block(30, 30);



        /*
|--------------------------------------------------------------------------
| Public Wishlist
|--------------------------------------------------------------------------
*/

Route::prefix('wishlist')
    ->name('wishlist.')
    ->group(function () {

        Route::get(
            '/',
            [GuestWishlistController::class, 'index']
        )->name('index');

        Route::post(
            '/products',
            [GuestWishlistController::class, 'products']
        )
            ->middleware('throttle:30,1,vtb-guest-wishlist')
            ->name('products');

    });


    /*
    |--------------------------------------------------------------------------
    | Login
    |--------------------------------------------------------------------------
    */

    Route::get('/login', [
        LoginController::class,
        'create'
    ])->name('login');


    Route::post('/login', [
        LoginController::class,
        'store'
    ])
        ->name('login.store')
        ->middleware('throttle:10,1')
        ->block(30, 30);


    /*
    |--------------------------------------------------------------------------
    | Google Authentication
    |--------------------------------------------------------------------------
    */

    Route::get('/auth/google', [
        GoogleController::class,
        'redirect'
    ])
        ->name('google.redirect')
        ->middleware('throttle:10,1')
        ->block(30, 30);


    Route::get('/auth/google/callback', [
        GoogleController::class,
        'callback'
    ])
        ->name('google.callback')
        ->middleware('throttle:20,1')
        ->block(60, 30);


    /*
    |--------------------------------------------------------------------------
    | Forgot Password
    |--------------------------------------------------------------------------
    */

    Route::get('/forgot-password', [
        ForgotPasswordController::class,
        'create'
    ])->name('password.request');


    Route::post('/forgot-password', [
        ForgotPasswordController::class,
        'store'
    ])
        ->name('password.email')
        ->middleware('throttle:5,1');


    /*
    |--------------------------------------------------------------------------
    | Reset Password
    |--------------------------------------------------------------------------
    */

    Route::get('/reset-password/{token}', [
        ResetPasswordController::class,
        'create'
    ])->name('password.reset');


    Route::post('/reset-password', [
        ResetPasswordController::class,
        'store'
    ])
        ->name('password.update')
        ->middleware('throttle:5,1');

});


/*
|--------------------------------------------------------------------------
| Logout
|--------------------------------------------------------------------------
*/

Route::post('/logout', [
    LoginController::class,
    'destroy'
])
    ->middleware('auth')
    ->name('logout')
    ->block(30, 30);


/*
|--------------------------------------------------------------------------
| Email Verification
|--------------------------------------------------------------------------
*/

Route::middleware([

    'auth',
    'account.active'

])->group(function () {

    Route::get('/email/verify', [
        EmailVerificationController::class,
        'notice'
    ])->name('verification.notice');


    Route::get('/email/verify/{id}/{hash}', [
        EmailVerificationController::class,
        'verify'
    ])
        ->middleware([
            'signed',
            'throttle:6,1'
        ])
        ->name('verification.verify')
        ->block(30, 30);


    Route::post('/email/verification-notification', [
        EmailVerificationController::class,
        'send'
    ])
        ->middleware('throttle:6,1')
        ->name('verification.send');

});


/*
|--------------------------------------------------------------------------
| Customer Account
|--------------------------------------------------------------------------
*/

Route::prefix('account')
    ->name('account.')
    ->middleware([

        'auth',
        'account.active',
        'verified'

    ])
    ->group(function () {

        /*
        |--------------------------------------------------------------------------
        | Dashboard
        |--------------------------------------------------------------------------
        */

        Route::get('/', [
            AccountController::class,
            'index'
        ])->name('index');


        /*
        |--------------------------------------------------------------------------
        | Customer Profile
        |--------------------------------------------------------------------------
        */

        Route::get('/profile', [
            ProfileController::class,
            'index'
        ])->name('profile');


        Route::patch('/profile', [
            ProfileController::class,
            'update'
        ])
            ->name('profile.update')
            ->middleware('throttle:10,1,vtb-profile')
            ->block(15, 15);


        /*
        |--------------------------------------------------------------------------
        | Delivery Addresses
        |--------------------------------------------------------------------------
        */

        Route::get('/addresses', [
            AddressController::class,
            'index'
        ])->name('addresses');


        Route::middleware(
            'throttle:20,1,vtb-addresses'
        )->group(function () {

            Route::post('/addresses', [
                AddressController::class,
                'store'
            ])
                ->name('addresses.store')
                ->block(15, 15);


            Route::patch('/addresses/{address}', [
                AddressController::class,
                'update'
            ])
                ->whereNumber('address')
                ->name('addresses.update')
                ->block(15, 15);


            Route::patch('/addresses/{address}/default', [
                AddressController::class,
                'setDefault'
            ])
                ->whereNumber('address')
                ->name('addresses.default')
                ->block(15, 15);


            Route::delete('/addresses/{address}', [
                AddressController::class,
                'destroy'
            ])
                ->whereNumber('address')
                ->name('addresses.destroy')
                ->block(15, 15);

        });


        /*
        |--------------------------------------------------------------------------
        | Account Security
        |--------------------------------------------------------------------------
        */

        Route::get('/security', [
            SecurityController::class,
            'index'
        ])->name('security');


        Route::patch('/security/password', [
            SecurityController::class,
            'updatePassword'
        ])
            ->name('security.password.update')
            ->middleware('throttle:5,1,vtb-password-change')
            ->block(30, 30);


        /*
        |--------------------------------------------------------------------------
        | Google Account Password Creation
        |--------------------------------------------------------------------------
        */

        Route::post(
            '/security/password/request',
            [
                SecurityController::class,
                'requestPasswordCreation'
            ]
        )
            ->name('security.password.request')
            ->middleware(
                'throttle:3,10,vtb-password-creation-request'
            )
            ->block(30, 30);


        Route::get(
            '/security/password/create/{token}',
            [
                SecurityController::class,
                'showCreatePassword'
            ]
        )
            ->where('token', '[a-f0-9]{64}')
            ->name('security.password.create')
            ->middleware(
                'throttle:10,1,vtb-password-creation-view'
            )
            ->block(15, 15);


        Route::post(
            '/security/password/create',
            [
                SecurityController::class,
                'storePassword'
            ]
        )
            ->name('security.password.store')
            ->middleware(
                'throttle:5,10,vtb-password-creation-store'
            )
            ->block(30, 30);


        /*
        |--------------------------------------------------------------------------
        | Active Device Management
        |--------------------------------------------------------------------------
        */

        Route::delete(
            '/security/sessions/others',
            [
                SessionController::class,
                'destroyOthers'
            ]
        )
            ->name('security.sessions.destroy-others')
            ->middleware(
                'throttle:3,10,vtb-session-revoke-all'
            )
            ->block(30, 30);


        Route::delete(
            '/security/sessions',
            [
                SessionController::class,
                'destroy'
            ]
        )
            ->name('security.sessions.destroy')
            ->middleware(
                'throttle:10,1,vtb-session-revoke'
            )
            ->block(30, 30);


        /*
        |--------------------------------------------------------------------------
        | Customer Wishlist
        |--------------------------------------------------------------------------
        */

        Route::get('/wishlist', [
            WishlistController::class,
            'index'
        ])->name('wishlist');


        Route::prefix('wishlist')
            ->name('wishlist.')
            ->group(function () {

                /*
                |--------------------------------------------------------------------------
                | Wishlist Summary
                |--------------------------------------------------------------------------
                */

                Route::get('/summary', [
                    WishlistController::class,
                    'summary'
                ])
                    ->name('summary')
                    ->middleware(
                        'throttle:120,1,vtb-wishlist-summary'
                    );


                /*
                |--------------------------------------------------------------------------
                | Add Product to Wishlist
                |--------------------------------------------------------------------------
                */

                Route::post('/items', [
                    WishlistController::class,
                    'store'
                ])
                    ->name('store')
                    ->middleware(
                        'throttle:60,1,vtb-wishlist-store'
                    )
                    ->block(15, 15);


                /*
                |--------------------------------------------------------------------------
                | Remove Product from Wishlist
                |--------------------------------------------------------------------------
                */

                Route::delete('/items/{productId}', [
                    WishlistController::class,
                    'destroy'
                ])
                    ->whereNumber('productId')
                    ->name('destroy')
                    ->middleware(
                        'throttle:60,1,vtb-wishlist-remove'
                    )
                    ->block(15, 15);


                /*
                |--------------------------------------------------------------------------
                | Clear Wishlist
                |--------------------------------------------------------------------------
                */

                Route::delete('/clear', [
                    WishlistController::class,
                    'clear'
                ])
                    ->name('clear')
                    ->middleware(
                        'throttle:5,1,vtb-wishlist-clear'
                    )
                    ->block(15, 15);


                /*
                |--------------------------------------------------------------------------
                | Merge Guest Wishlist
                |--------------------------------------------------------------------------
                */

                Route::post('/merge', [
                    WishlistController::class,
                    'merge'
                ])
                    ->name('merge')
                    ->middleware(
                        'throttle:5,1,vtb-wishlist-merge'
                    )
                    ->block(15, 15);

            });

    });