@extends('account.layout')

@section('title', 'My Wishlist')

@section('content')

    @include('wishlist.content', [

        'mode' => 'member',

        'initialCount' => $wishlistSummary['count'],

        'items' => $items,

        'wishlists' => $wishlists,

    ])

@endsection