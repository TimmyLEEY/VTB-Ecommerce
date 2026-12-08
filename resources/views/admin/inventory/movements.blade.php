@extends('admin.layout')

@section('title', 'Inventory Movement History')

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/admin-inventory.css') }}">
@endpush

@section('content')

    <div class="vi-page vi-movements-page">

        {{-- Page Header --}}

        <div class="vi-page-header">

            <div>

                <a href="{{ route('admin.inventory.index') }}" class="vi-back-link">

                    <i data-lucide="arrow-left"></i>

                    Back to inventory

                </a>

                <div class="vi-eyebrow">
                    Inventory management
                </div>

                <h1>Movement History</h1>

                <p>
                    Monitor and audit every stock movement
                    across your store.
                </p>

            </div>

            <div class="vi-header-actions">

                <a href="{{ route('admin.inventory.index') }}" class="vi-button vi-button-secondary">

                    <i data-lucide="package"></i>

                    Manage inventory

                </a>

            </div>

        </div>


        {{-- Audit Notice --}}

        <div class="vi-security-notice">

            <i data-lucide="shield-check"></i>

            <div>

                <strong>Inventory audit trail</strong>

                <p>
                    Inventory movements are recorded automatically
                    when stock is adjusted, reserved, released,
                    sold or restocked.

                    This history is read-only through the
                    administration interface.
                </p>

            </div>

        </div>


        {{-- Movement History Panel --}}

        <section class="vi-panel">

            <div class="vi-panel-heading">

                <div>

                    <h2>All stock movements</h2>

                    <p>
                        Track inventory changes and administrator
                        activities across all product variants.
                    </p>

                </div>

                <span class="vi-result-count">

                    {{ number_format($movements->total()) }}

                    {{ $movements->total() === 1 ? 'movement' : 'movements' }}

                </span>

            </div>


            {{-- Search and Filters --}}

            <form method="GET" action="{{ route('admin.inventory.movements') }}" class="vi-filter-form vi-movement-filters">

                <div class="vi-search-field">

                    <i data-lucide="search"></i>

                    <input type="search" name="search" maxlength="100" value="{{ $filters['search'] ?? '' }}"
                        placeholder="Product, SKU, admin or reason..." aria-label="Search inventory movements">

                </div>


                {{-- Movement Type --}}

                <select name="type" aria-label="Movement type">

                    <option value="">
                        All movement types
                    </option>

                    @foreach ($movementTypes as $type)
                        <option value="{{ $type->value }}" @selected(($filters['type'] ?? '') === $type->value)>

                            {{ $type->label() }}

                        </option>
                    @endforeach

                </select>


                {{-- Start Date --}}

                <div class="vi-date-field">

                    <label for="date_from">
                        From
                    </label>

                    <input type="date" id="date_from" name="date_from" value="{{ $filters['date_from'] ?? '' }}">

                </div>


                {{-- End Date --}}

                <div class="vi-date-field">

                    <label for="date_to">
                        To
                    </label>

                    <input type="date" id="date_to" name="date_to" value="{{ $filters['date_to'] ?? '' }}">

                </div>


                <button type="submit" class="vi-button vi-button-primary">

                    <i data-lucide="list-filter"></i>

                    Apply filters

                </button>


                <a href="{{ route('admin.inventory.movements') }}" class="vi-button vi-button-secondary">

                    <i data-lucide="rotate-ccw"></i>

                    Reset

                </a>

            </form>


            {{-- Validation Errors --}}

            @if ($errors->any())

                <div class="vi-security-notice" role="alert">

                    <i data-lucide="alert-circle"></i>

                    <div>

                        @foreach ($errors->all() as $error)
                            <p>{{ $error }}</p>
                        @endforeach

                    </div>

                </div>

            @endif


            {{-- Movement Table --}}

            <div class="vi-table-wrapper">

                <table class="vi-table vi-movement-table">

                    <thead>

                        <tr>

                            <th scope="col">Movement</th>

                            <th scope="col">Product / Variant</th>

                            <th scope="col">Stock change</th>

                            <th scope="col">Physical stock</th>

                            <th scope="col">Reserved change</th>

                            <th scope="col">Reserved stock</th>

                            <th scope="col">Available stock</th>

                            <th scope="col">Performed by</th>

                            <th scope="col">Reason</th>

                            <th scope="col">Date & time</th>

                        </tr>

                    </thead>

                    <tbody>

                        @forelse($movements as $movement)
                            @php

                                $stockChange = (int) $movement->stock_change;

                                $reservedChange = (int) $movement->reserved_change;

                                $availableBefore = $movement->stock_before - $movement->reserved_before;

                                $availableAfter = $movement->stock_after - $movement->reserved_after;

                                $stockClass = match (true) {
                                    $stockChange > 0 => 'vi-text-green',

                                    $stockChange < 0 => 'vi-text-red',

                                    default => '',
                                };

                                $reservedClass = match (true) {
                                    $reservedChange > 0 => 'vi-text-orange',

                                    $reservedChange < 0 => 'vi-text-blue',

                                    default => '',
                                };

                            @endphp

                            <tr>

                                {{-- Movement Type --}}

                                <td>

                                    <div class="vi-movement-type">

                                        {{ $movement->type->label() }}

                                    </div>

                                    <div class="vi-movement-reference">

                                        #{{ $movement->id }}

                                    </div>

                                </td>


                                {{-- Product Snapshot --}}

                                <td>

                                    <strong>

                                        {{ $movement->product_name ?? 'Unknown product' }}

                                    </strong>

                                    <div class="vi-movement-reference">

                                        {{ $movement->variant_sku ?? '—' }}

                                    </div>

                                    <div class="vi-movement-reference">

                                        {{ $movement->color ?? '—' }}

                                        /

                                        {{ $movement->size ?? '—' }}

                                    </div>

                                </td>


                                {{-- Physical Stock Change --}}

                                <td>

                                    <span class="vi-number {{ $stockClass }}">

                                        {{ $stockChange > 0 ? '+' : '' }}

                                        {{ number_format($stockChange) }}

                                    </span>

                                </td>


                                {{-- Physical Before and After --}}

                                <td>

                                    <span class="vi-number">

                                        {{ number_format($movement->stock_before) }}

                                        &rarr;

                                        {{ number_format($movement->stock_after) }}

                                    </span>

                                </td>


                                {{-- Reserved Stock Change --}}

                                <td>

                                    <span class="vi-number {{ $reservedClass }}">

                                        {{ $reservedChange > 0 ? '+' : '' }}

                                        {{ number_format($reservedChange) }}

                                    </span>

                                </td>


                                {{-- Reserved Before and After --}}

                                <td>

                                    <span class="vi-number">

                                        {{ number_format($movement->reserved_before) }}

                                        &rarr;

                                        {{ number_format($movement->reserved_after) }}

                                    </span>

                                </td>


                                {{-- Available Before and After --}}

                                <td>

                                    <span class="vi-number">

                                        {{ number_format($availableBefore) }}

                                        &rarr;

                                        {{ number_format($availableAfter) }}

                                    </span>

                                </td>


                                {{-- Administrator / System --}}

                                <td>

                                    <strong>

                                        {{ $movement->actor_name ?? ($movement->actor_type === 'system' ? 'System' : 'Unknown actor') }}

                                    </strong>

                                    <div class="vi-movement-reference">

                                        {{ ucfirst($movement->actor_type ?? 'unknown') }}

                                    </div>

                                </td>


                                {{-- Transaction Reason --}}

                                <td>

                                    <div class="vi-movement-reason">

                                        {{ $movement->reason ?? '—' }}

                                    </div>

                                </td>


                                {{-- Date and Time --}}

                                <td>

                                    <div class="vi-movement-date">

                                        {{ $movement->created_at?->format('d M Y') ?? '—' }}

                                    </div>

                                    <div class="vi-movement-reference">

                                        {{ $movement->created_at?->format('h:i:s A') ?? '—' }}

                                    </div>

                                </td>

                            </tr>

                        @empty

                            <tr>

                                <td colspan="10">

                                    <div class="vi-empty-state">

                                        <i data-lucide="history"></i>

                                        <h3>No movements found</h3>

                                        <p>
                                            No inventory transactions match
                                            your current search or filters.
                                        </p>

                                        <a href="{{ route('admin.inventory.movements') }}"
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


            {{-- Pagination --}}

            @if ($movements->hasPages())

                <div class="vi-pagination">

                    <div>

                        Showing

                        <strong>
                            {{ $movements->firstItem() }}
                        </strong>

                        to

                        <strong>
                            {{ $movements->lastItem() }}
                        </strong>

                        of

                        <strong>
                            {{ number_format($movements->total()) }}
                        </strong>

                        movements

                    </div>

                    <div class="vi-pagination-actions">

                        @if ($movements->onFirstPage())
                            <span class="vi-page-disabled">

                                <i data-lucide="chevron-left"></i>

                                Previous

                            </span>
                        @else
                            <a href="{{ $movements->previousPageUrl() }}" class="vi-button vi-button-secondary">

                                <i data-lucide="chevron-left"></i>

                                Previous

                            </a>
                        @endif


                        <span class="vi-current-page">

                            {{ $movements->currentPage() }}

                            /

                            {{ $movements->lastPage() }}

                        </span>


                        @if ($movements->hasMorePages())
                            <a href="{{ $movements->nextPageUrl() }}" class="vi-button vi-button-secondary">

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

    </div>

@endsection
