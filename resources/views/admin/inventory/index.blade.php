@extends('admin.layout')

@section('title', 'Inventory Management')

@section('breadcrumb', 'Commerce / Inventory')

@push('styles')
    <link rel="stylesheet"
          href="{{ asset('css/admin-inventory.css') }}">
@endpush

@section('content')

@php
    $totalActive = $statistics['active_variants'];

    $healthyStock = max(
        0,
        $totalActive
        - $statistics['low_stock']
        - $statistics['out_of_stock']
    );

    $healthyPercentage = $totalActive > 0
        ? ($healthyStock / $totalActive) * 100
        : 0;

    $lowPercentage = $totalActive > 0
        ? ($statistics['low_stock'] / $totalActive) * 100
        : 0;

    $outPercentage = $totalActive > 0
        ? ($statistics['out_of_stock'] / $totalActive) * 100
        : 0;
@endphp

<div class="vi-page">

    {{-- PAGE HEADER --}}

    <div class="vi-page-header">

        <div>

            <span class="vi-eyebrow">
                COMMERCE MANAGEMENT
            </span>

            <h1>Inventory management</h1>

            <p>
                Monitor stock levels, manage inventory
                and maintain accurate product availability.
            </p>

        </div>

        <div class="vi-header-actions">

            <a href="{{ route('admin.inventory.movements') }}"
               class="vi-button vi-button-secondary">

                <i data-lucide="history"></i>

                Movement history

            </a>

            <a href="{{ route('admin.inventory.export', $filters) }}"
               class="vi-button vi-button-primary"
               data-no-loader>

                <i data-lucide="download"></i>

                Export inventory

            </a>

        </div>

    </div>


    {{-- INVENTORY STATISTICS --}}

    <div class="vi-stat-grid">

        <article class="vi-stat-card">

            <div class="vi-stat-top">

                <span>Physical stock</span>

                <div class="vi-stat-icon">
                    <i data-lucide="boxes"></i>
                </div>

            </div>

            <strong>
                {{ number_format($statistics['physical_stock']) }}
            </strong>

            <small>
                Total units held in inventory
            </small>

        </article>


        <article class="vi-stat-card">

            <div class="vi-stat-top">

                <span>Unreserved stock</span>

                <div class="vi-stat-icon vi-icon-green">
                    <i data-lucide="package-check"></i>
                </div>

            </div>

            <strong class="vi-text-green">
                {{ number_format($statistics['available_stock']) }}
            </strong>

            <small>
                Physical units not reserved
            </small>

        </article>


        <article class="vi-stat-card">

            <div class="vi-stat-top">

                <span>Reserved stock</span>

                <div class="vi-stat-icon vi-icon-blue">
                    <i data-lucide="lock-keyhole"></i>
                </div>

            </div>

            <strong>
                {{ number_format($statistics['reserved_stock']) }}
            </strong>

            <small>
                Units held by order reservations
            </small>

        </article>


        <article class="vi-stat-card">

            <div class="vi-stat-top">

                <span>Low-stock variants</span>

                <div class="vi-stat-icon vi-icon-orange">
                    <i data-lucide="triangle-alert"></i>
                </div>

            </div>

            <strong class="vi-text-orange">
                {{ number_format($statistics['low_stock']) }}
            </strong>

            <a href="{{ route('admin.inventory.index', [
                'status' => 'low_stock'
            ]) }}">

                Review low stock

                <i data-lucide="arrow-up-right"></i>

            </a>

        </article>


        <article class="vi-stat-card">

            <div class="vi-stat-top">

                <span>Out of stock</span>

                <div class="vi-stat-icon vi-icon-red">
                    <i data-lucide="package-x"></i>
                </div>

            </div>

            <strong class="vi-text-red">
                {{ number_format($statistics['out_of_stock']) }}
            </strong>

            <a href="{{ route('admin.inventory.index', [
                'status' => 'out_of_stock'
            ]) }}">

                Review unavailable stock

                <i data-lucide="arrow-up-right"></i>

            </a>

        </article>


        <article class="vi-stat-card">

            <div class="vi-stat-top">

                <span>Total variants</span>

                <div class="vi-stat-icon">
                    <i data-lucide="layers"></i>
                </div>

            </div>

            <strong>
                {{ number_format($statistics['total_variants']) }}
            </strong>

            <small>
                {{ number_format($statistics['active_variants']) }}
                active variants
            </small>

        </article>

    </div>


    {{-- INVENTORY HEALTH --}}

    <div class="vi-overview-grid">

        <section class="vi-panel">

            <div class="vi-panel-heading">

                <div>

                    <h2>Inventory health</h2>

                    <p>
                        Stock distribution across active variants.
                    </p>

                </div>

                <i data-lucide="chart-pie"></i>

            </div>

            <div class="vi-health-bar"
                 role="img"
                 aria-label="{{ $healthyStock }} healthy,
                 {{ $statistics['low_stock'] }} low stock,
                 {{ $statistics['out_of_stock'] }} out of stock">

                <div class="vi-health-healthy"
                     style="width: {{ $healthyPercentage }}%">
                </div>

                <div class="vi-health-low"
                     style="width: {{ $lowPercentage }}%">
                </div>

                <div class="vi-health-out"
                     style="width: {{ $outPercentage }}%">
                </div>

            </div>

            <div class="vi-health-legend">

                <div>

                    <span class="vi-legend-dot vi-dot-green"></span>

                    <span>Healthy stock</span>

                    <strong>
                        {{ number_format($healthyStock) }}
                    </strong>

                </div>

                <div>

                    <span class="vi-legend-dot vi-dot-orange"></span>

                    <span>Low stock</span>

                    <strong>
                        {{ number_format($statistics['low_stock']) }}
                    </strong>

                </div>

                <div>

                    <span class="vi-legend-dot vi-dot-red"></span>

                    <span>Out of stock</span>

                    <strong>
                        {{ number_format($statistics['out_of_stock']) }}
                    </strong>

                </div>

            </div>

        </section>


        <section class="vi-panel">

            <div class="vi-panel-heading">

                <div>

                    <h2>Inventory attention</h2>

                    <p>
                        Variants requiring administrative review.
                    </p>

                </div>

                <i data-lucide="activity"></i>

            </div>

            <div class="vi-attention-list">

                <a href="{{ route('admin.inventory.index', [
                    'status' => 'fully_reserved'
                ]) }}">

                    <div class="vi-attention-icon vi-icon-blue">

                        <i data-lucide="lock"></i>

                    </div>

                    <div>

                        <strong>Fully reserved</strong>

                        <small>
                            All physical units are reserved
                        </small>

                    </div>

                    <b>
                        {{ number_format($statistics['fully_reserved']) }}
                    </b>

                    <i data-lucide="chevron-right"></i>

                </a>


                <a href="{{ route('admin.inventory.index', [
                    'status' => 'inactive'
                ]) }}">

                    <div class="vi-attention-icon">

                        <i data-lucide="eye-off"></i>

                    </div>

                    <div>

                        <strong>Inactive variants</strong>

                        <small>
                            Variants disabled from purchasing
                        </small>

                    </div>

                    <b>
                        {{ number_format($statistics['inactive_variants']) }}
                    </b>

                    <i data-lucide="chevron-right"></i>

                </a>

            </div>

        </section>

    </div>


    {{-- INVENTORY TABLE --}}

    <section class="vi-panel vi-inventory-panel">

        <div class="vi-panel-heading">

            <div>

                <h2>Product inventory</h2>

                <p>
                    Manage stock by individual colour and size.
                </p>

            </div>

            <span class="vi-result-count">

                {{ number_format($variants->total()) }}
                variants

            </span>

        </div>


        {{-- SEARCH AND FILTERS --}}

        <form method="GET"
              action="{{ route('admin.inventory.index') }}"
              class="vi-filter-form">

            <div class="vi-search-field">

                <i data-lucide="search"></i>

                <input type="search"
                       name="search"
                       maxlength="100"
                       value="{{ $filters['search'] ?? '' }}"
                       placeholder="Search product, SKU, colour..."
                       aria-label="Search inventory">

            </div>


            <select name="category"
                    aria-label="Filter by category">

                <option value="">All categories</option>

                @foreach($categories as $category)

                    <option value="{{ $category->id }}"
                        @selected(
                            (string) ($filters['category'] ?? '')
                            === (string) $category->id
                        )>

                        {{ $category->name }}

                    </option>

                @endforeach

            </select>


            <select name="color"
                    aria-label="Filter by colour">

                <option value="">All colours</option>

                @foreach($colors as $color)

                    <option value="{{ $color }}"
                        @selected(
                            ($filters['color'] ?? '') === $color
                        )>

                        {{ $color }}

                    </option>

                @endforeach

            </select>


            <select name="size"
                    aria-label="Filter by size">

                <option value="">All sizes</option>

                @foreach($sizes as $size)

                    <option value="{{ $size }}"
                        @selected(
                            ($filters['size'] ?? '') === $size
                        )>

                        {{ $size }}

                    </option>

                @endforeach

            </select>


            <select name="status"
                    aria-label="Filter by stock status">

                <option value="">All statuses</option>

                @foreach([
                    'in_stock' => 'Healthy stock',
                    'low_stock' => 'Low stock',
                    'out_of_stock' => 'Out of stock',
                    'fully_reserved' => 'Fully reserved',
                    'inactive' => 'Inactive',
                ] as $value => $label)

                    <option value="{{ $value }}"
                        @selected(
                            ($filters['status'] ?? '') === $value
                        )>

                        {{ $label }}

                    </option>

                @endforeach

            </select>


            <button type="submit"
                    class="vi-button vi-button-primary">

                <i data-lucide="list-filter"></i>

                Filter

            </button>

            @if(collect($filters)->filter()->isNotEmpty())

                <a href="{{ route('admin.inventory.index') }}"
                   class="vi-button vi-button-secondary">

                    Reset

                </a>

            @endif

        </form>


        {{-- TABLE CONTENT --}}

        <div class="vi-table-wrapper">

            <table class="vi-table">

                <thead>

                    <tr>

                        <th>Product / SKU</th>

                        <th>Variant</th>

                        <th>Physical</th>

                        <th>Reserved</th>

                        <th>Available</th>

                        <th>Status</th>

                        <th>Action</th>

                    </tr>

                </thead>

                <tbody>

                    @forelse($variants as $variant)

                        @php

                            $product = $variant->product;

                            $image = $variant->inventory_image;

                            $available = $variant->available_stock;

                            $status = match (true) {

                                !$variant->is_inventory_active => [
                                    'Inactive',
                                    'inactive'
                                ],

                                $variant->is_fully_reserved => [
                                    'Fully reserved',
                                    'reserved'
                                ],

                                $available <= 0 => [
                                    'Out of stock',
                                    'out'
                                ],

                                $variant->is_low_stock => [
                                    'Low stock',
                                    'low'
                                ],

                                default => [
                                    'In stock',
                                    'healthy'
                                ],

                            };

                            $hex = preg_match(
                                '/^#[0-9a-fA-F]{6}$/',
                                $variant->color_hex ?? ''
                            )
                                ? $variant->color_hex
                                : '#d1d5db';

                        @endphp

                        <tr>

                            <td>

                                <div class="vi-product-cell">

                                    <div class="vi-product-image">

                                        @if($image?->thumbnail_url)

                                            <img
                                                src="{{ $image->thumbnail_url }}"
                                                alt="{{ $product->name }}"
                                                loading="lazy">

                                        @else

                                            <i data-lucide="shirt"></i>

                                        @endif

                                    </div>

                                    <div>

                                        <strong>
                                            {{ $product?->name ?? 'Unavailable product' }}
                                        </strong>

                                        <small>
                                            {{ $variant->sku }}
                                        </small>

                                        <small>
                                            {{ $product?->category?->name ?? 'Uncategorized' }}
                                        </small>

                                    </div>

                                </div>

                            </td>


                            <td>

                                <div class="vi-variant-colour">

                                    <span class="vi-colour-swatch"
                                          style="background: {{ $hex }}">
                                    </span>

                                    {{ $variant->color }}

                                </div>

                                <small class="vi-size-label">

                                    Size: {{ $variant->size }}

                                </small>

                            </td>


                            <td class="vi-number">

                                {{ number_format($variant->stock) }}

                            </td>


                            <td class="vi-number vi-reserved-number">

                                {{ number_format($variant->reserved_stock) }}

                            </td>


                            <td>

                                <strong class="vi-number">

                                    {{ number_format($available) }}

                                </strong>

                                <small class="vi-threshold">

                                    Threshold:
                                    {{ $variant->low_stock_threshold }}

                                </small>

                            </td>


                            <td>

                                <span class="vi-status vi-status-{{ $status[1] }}">

                                    <span></span>

                                    {{ $status[0] }}

                                </span>

                            </td>


                            <td>

                                <a href="{{ route('admin.inventory.show', $variant) }}"
                                   class="vi-manage-button">

                                    <i data-lucide="settings-2"></i>

                                    Manage

                                </a>

                            </td>

                        </tr>

                    @empty

                        <tr>

                            <td colspan="7">

                                <div class="vi-empty-state">

                                    <i data-lucide="package-search"></i>

                                    <h3>No inventory records found</h3>

                                    <p>
                                        Try changing your search
                                        or stock filters.
                                    </p>

                                    <a href="{{ route('admin.inventory.index') }}"
                                       class="vi-button vi-button-secondary">

                                        Clear filters

                                    </a>

                                </div>

                            </td>

                        </tr>

                    @endforelse

                </tbody>

            </table>

        </div>


        {{-- PAGINATION --}}

        @if($variants->hasPages())

            <div class="vi-pagination">

                <span>

                    Showing {{ $variants->firstItem() }}
                    – {{ $variants->lastItem() }}
                    of {{ $variants->total() }} variants

                </span>

                <div class="vi-pagination-actions">

                    @if($variants->onFirstPage())

                        <span class="vi-page-disabled">

                            <i data-lucide="chevron-left"></i>

                            Previous

                        </span>

                    @else

                        <a href="{{ $variants->previousPageUrl() }}">

                            <i data-lucide="chevron-left"></i>

                            Previous

                        </a>

                    @endif

                    <span class="vi-current-page">

                        {{ $variants->currentPage() }}
                        /
                        {{ $variants->lastPage() }}

                    </span>

                    @if($variants->hasMorePages())

                        <a href="{{ $variants->nextPageUrl() }}">

                            Next

                            <i data-lucide="chevron-right"></i>

                        </a>

                    @else

                        <span class="vi-page-disabled">

                            Next

                            <i data-lucide="chevron-right"></i>

                        </span>

                    @endif

                </div>

            </div>

        @endif

    </section>


    {{-- RECENT INVENTORY ACTIVITY --}}

    <section class="vi-panel">

        <div class="vi-panel-heading">

            <div>

                <h2>Recent inventory activity</h2>

                <p>
                    Latest recorded stock and reservation movements.
                </p>

            </div>

            <a href="{{ route('admin.inventory.movements') }}"
               class="vi-text-link">

                View all activity

                <i data-lucide="arrow-right"></i>

            </a>

        </div>


        <div class="vi-activity-list">

            @forelse($recentMovements as $movement)

                <article class="vi-activity-item">

                    <div class="vi-activity-icon
                        {{ $movement->stock_change > 0
                            ? 'vi-icon-green'
                            : ($movement->stock_change < 0
                                ? 'vi-icon-red'
                                : 'vi-icon-blue') }}">

                        <i data-lucide="{{
                            $movement->stock_change > 0
                                ? 'arrow-down-left'
                                : ($movement->stock_change < 0
                                    ? 'arrow-up-right'
                                    : 'repeat-2')
                        }}"></i>

                    </div>

                    <div class="vi-activity-details">

                        <strong>

                            {{ $movement->type->label() }}

                        </strong>

                        <p>

                            {{ $movement->product_name }}

                            · {{ $movement->color }}

                            · {{ $movement->size }}

                        </p>

                        <small>

                            {{ $movement->actor_name ?? 'System' }}

                            · {{ $movement->created_at?->diffForHumans() }}

                        </small>

                    </div>

                    <div class="vi-activity-quantity">

                        <strong class="{{
                            $movement->stock_change > 0
                                ? 'vi-text-green'
                                : ($movement->stock_change < 0
                                    ? 'vi-text-red'
                                    : '')
                        }}">

                            {{ $movement->stock_change > 0 ? '+' : '' }}

                            {{ number_format($movement->stock_change) }}

                        </strong>

                        <small>Physical stock</small>

                        @if($movement->reserved_change !== 0)

                            <small class="vi-reserved-number">

                                Reserved:

                                {{ $movement->reserved_change > 0 ? '+' : '' }}

                                {{ $movement->reserved_change }}

                            </small>

                        @endif

                    </div>

                </article>

            @empty

                <div class="vi-empty-state">

                    <i data-lucide="history"></i>

                    <h3>No inventory activity yet</h3>

                    <p>
                        Stock movements will appear here
                        when inventory transactions are recorded.
                    </p>

                </div>

            @endforelse

        </div>

    </section>


    {{-- INVENTORY INTEGRITY NOTICE --}}

    <div class="vi-security-notice">

        <i data-lucide="shield-check"></i>

        <div>

            <strong>Inventory integrity protection</strong>

            <p>
                Stock adjustments are recorded in the inventory
                movement history. Reserved quantities are protected
                against unauthorized stock deductions.
            </p>

        </div>

    </div>

</div>

@endsection