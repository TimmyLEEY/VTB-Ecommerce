<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <meta name="csrf-token"
          content="{{ csrf_token() }}">

    <meta name="robots"
          content="noindex, nofollow">

    <meta name="referrer"
          content="no-referrer">

    <meta name="theme-color"
          content="#f6f5f2">

    <title>My Wishlist — VTB</title>

    <link rel="icon"
          href="{{ asset('images/vtb-logo.png') }}">

    @vite([
        'resources/css/app.css',
        'resources/js/app.js',
    ])

</head>

<body class="vtb-guest-wishlist-page">

    <x-navbar/>

    <main class="vtb-guest-wishlist-container">

        <nav class="vtb-wl-breadcrumb"
             aria-label="Breadcrumb">

            <a href="{{ route('home') }}">

                Home

            </a>

            <span>/</span>

            <span aria-current="page">

                Wishlist

            </span>

        </nav>

        @include('wishlist.content', [

            'mode' => 'guest',

            'initialCount' => 0,

            'items' => [],

        ])

    </main>

    <x-footer/>

</body>

</html>