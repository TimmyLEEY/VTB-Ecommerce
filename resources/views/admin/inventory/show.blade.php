@extends('admin.layout')

@section('title', 'Manage Inventory')

@section('breadcrumb', 'Commerce / Inventory / Manage')

@push('styles')
    <link rel="stylesheet"
          href="{{ asset('css/admin-inventory.css') }}">
@endpush

@section('content')

@php

    $product = $variant->product;

    $image = $variant->inventory_image;

    $available = $variant->available_stock;

    $status = match (true) {

        !$variant->is_inventory_active => ['Inactive', 'inactive'],

        $variant->is_fully_reserved => [
            'Fully reserved', 'reserved'
        ],

        $available <= 0 => ['Out of stock', 'out'],

        $variant->is_low_stock => ['Low stock', 'low'],

        default => ['In stock', 'healthy'],

    };

    $hex = preg_match(
        '/^#[0-9a-fA-F]{6}$/',
        $variant->color_hex ?? ''
    )
        ? $variant->color_hex
        : '#d1d5db';

@endphp

<div class="vi-page">

    {{-- BACK NAVIGATION --}}

    <a href="{{ route('admin.inventory.index') }}"
       class="vi-back-link">

        <i data-lucide="arrow-left"></i>

        Back to inventory

    </a>


    {{-- PAGE HEADER --}}

    <div class="vi-page-header">

        <div>

            <span class="vi-eyebrow">
                INVENTORY CONTROL
            </span>

            <h1>Manage stock</h1>

            <p>
                Review inventory balances and record
                stock adjustments for this product variant.
            </p>

        </div>

        <div class="vi-header-actions">

            <a href="{{ route('admin.inventory.movements', [
                'search' => $variant->sku
            ]) }}"
               class="vi-button vi-button-secondary">

                <i data-lucide="history"></i>

                Movement history

            </a>

        </div>

    </div>


    <div class="vi-detail-grid">

        {{-- LEFT COLUMN --}}

        <div style="display: flex;
                    flex-direction: column;
                    gap: 24px;
                    min-width: 0;">

            {{-- PRODUCT INFORMATION --}}

            <section class="vi-panel">

                <div class="vi-panel-heading">

                    <div>

                        <h2>Product information</h2>

                        <p>
                            Selected inventory variant.
                        </p>

                    </div>

                    <i data-lucide="shirt"></i>

                </div>


                <div class="vi-variant-profile">

                    <div class="vi-variant-profile-image">

                        @if($image?->thumbnail_url)

                            <img
                                src="{{ $image->thumbnail_url }}"
                                alt="{{ $product->name }}">

                        @else

                            <i data-lucide="shirt"></i>

                        @endif

                    </div>

                    <div>

                        <h2>{{ $product->name }}</h2>

                        <p>{{ $variant->sku }}</p>

                        <p>
                            {{ $product->category?->name
                                ?? 'Uncategorized' }}
                        </p>

                        <div class="vi-variant-colour"
                             style="margin: 12px 0;">

                            <span
                                class="vi-colour-swatch"
                                style="background: {{ $hex }}">
                            </span>

                            {{ $variant->color }}

                            · Size {{ $variant->size }}

                        </div>

                        <span class="vi-status vi-status-{{ $status[1] }}">

                            <span></span>

                            {{ $status[0] }}

                        </span>

                    </div>

                </div>


                {{-- PRODUCT ATTRIBUTES --}}

                <div class="vi-preview-row">

                    <span>Variant ID</span>

                    <strong>#{{ $variant->id }}</strong>

                </div>

                <div class="vi-preview-row">

                    <span>Low-stock threshold</span>

                    <strong>
                        {{ $variant->low_stock_threshold }}
                        units
                    </strong>

                </div>

                <div class="vi-preview-row">

                    <span>Variant status</span>

                    <strong>
                        {{ $variant->is_active
                            ? 'Active'
                            : 'Inactive' }}
                    </strong>

                </div>

                <div class="vi-preview-row">

                    <span>Product status</span>

                    <strong>
                        {{ $product->is_active
                            ? 'Published'
                            : 'Unpublished' }}
                    </strong>

                </div>

                @if(auth()->user()->hasAdminPermission('products.manage'))

                    <a href="{{ route('admin.products.edit', $product) }}"
                       class="vi-button vi-button-secondary"
                       style="margin-top: 20px;">

                        <i data-lucide="external-link"></i>

                        Edit product details

                    </a>

                @endif

            </section>


            {{-- CURRENT INVENTORY BALANCE --}}

            <section class="vi-panel">

                <div class="vi-panel-heading">

                    <div>

                        <h2>Current stock balance</h2>

                        <p>
                            Recorded inventory quantities.
                        </p>

                    </div>

                    <i data-lucide="boxes"></i>

                </div>


                <div class="vi-balance-grid">

                    <div class="vi-balance-card">

                        <span>Physical</span>

                        <strong>
                            {{ number_format($variant->stock) }}
                        </strong>

                    </div>

                    <div class="vi-balance-card">

                        <span>Reserved</span>

                        <strong class="vi-text-blue">

                            {{ number_format($variant->reserved_stock) }}

                        </strong>

                    </div>

                    <div class="vi-balance-card">

                        <span>Available</span>

                        <strong class="vi-text-green">

                            {{ number_format($available) }}

                        </strong>

                    </div>

                </div>


                @php

                    $physical = (int) $variant->stock;

                    $availablePercentage = $physical > 0
                        ? ($available / $physical) * 100
                        : 0;

                    $reservedPercentage = $physical > 0
                        ? ($variant->reserved_stock / $physical) * 100
                        : 0;

                @endphp

                <div class="vi-health-bar"
                     role="img"
                     aria-label="{{ $available }} available,
                     {{ $variant->reserved_stock }} reserved">

                    <div
                        style="width: {{ $availablePercentage }}%;
                               background: #648c70;">
                    </div>

                    <div
                        style="width: {{ $reservedPercentage }}%;
                               background: #7894b3;">
                    </div>

                </div>


                <div class="vi-health-legend">

                    <div>

                        <span class="vi-legend-dot vi-dot-green">
                        </span>

                        <span>Available stock</span>

                        <strong>
                            {{ number_format($available) }}
                        </strong>

                    </div>

                    <div>

                        <span class="vi-legend-dot"
                              style="background: #7894b3;">
                        </span>

                        <span>Reserved stock</span>

                        <strong>
                            {{ number_format($variant->reserved_stock) }}
                        </strong>

                    </div>

                </div>

                <div class="vi-security-notice"
                     style="margin-top: 20px;">

                    <i data-lucide="shield-check"></i>

                    <div>

                        <strong>Reservation protection</strong>

                        <p>
                            Reserved units cannot be removed
                            through manual stock adjustments.
                        </p>

                    </div>

                </div>

            </section>

        </div>


        {{-- RIGHT COLUMN: STOCK ADJUSTMENT --}}

        <section class="vi-panel">

            <div class="vi-panel-heading">

                <div>

                    <h2>Record stock adjustment</h2>

                    <p>
                        Add or remove physical inventory
                        with a documented reason.
                    </p>

                </div>

                <i data-lucide="settings-2"></i>

            </div>


            @if(!$variant->is_inventory_active)

                <div class="vi-security-notice"
                     style="margin-bottom: 20px;">

                    <i data-lucide="info"></i>

                    <div>

                        <strong>Purchasing availability</strong>

                        <p>
                            This product or variant is inactive.
                            Adjusting inventory does not
                            automatically publish or activate it.
                        </p>

                    </div>

                </div>

            @endif


            <form
                method="POST"
                action="{{ route('admin.inventory.adjust', $variant) }}"
                class="vi-adjustment-form"
                id="vi-adjustment-form"
                data-stock="{{ $variant->stock }}"
                data-reserved="{{ $variant->reserved_stock }}"
                data-loader-message="Recording inventory adjustment...">

                @csrf

                <input
                    type="hidden"
                    name="operation_id"
                    value="{{ old('operation_id', $operationId) }}">


                {{-- ADJUSTMENT TYPE --}}

                <div class="vi-field">

                    <label for="vi-adjustment-type">

                        Adjustment type

                    </label>

                    <select
                        name="type"
                        id="vi-adjustment-type"
                        required>

                        <option value="">
                            Select adjustment type
                        </option>

                        @foreach($adjustmentTypes as $type)

                            <option
                                value="{{ $type->value }}"
                                @selected(
                                    old('type') === $type->value
                                )>

                                {{ $type->label() }}

                            </option>

                        @endforeach

                    </select>

                    <small id="vi-type-description">

                        Select the reason for changing
                        the physical stock balance.

                    </small>

                    @error('type')

                        <span class="vi-field-error">

                            {{ $message }}

                        </span>

                    @enderror

                </div>


                {{-- QUANTITY --}}

                <div class="vi-field">

                    <label for="vi-adjustment-quantity">

                        Quantity

                    </label>

                    <input
                        type="number"
                        name="quantity"
                        id="vi-adjustment-quantity"
                        value="{{ old('quantity') }}"
                        min="1"
                        max="1000000"
                        step="1"
                        inputmode="numeric"
                        placeholder="Enter number of units"
                        required>

                    <small>

                        Enter a positive whole number.
                        The adjustment type determines
                        whether stock is added or removed.

                    </small>

                    @error('quantity')

                        <span class="vi-field-error">

                            {{ $message }}

                        </span>

                    @enderror

                </div>


                {{-- ADJUSTMENT REASON --}}

                <div class="vi-field">

                    <label for="vi-adjustment-reason">

                        Reason for adjustment

                    </label>

                    <textarea
                        name="reason"
                        id="vi-adjustment-reason"
                        maxlength="1000"
                        placeholder="Explain why this inventory adjustment is necessary..."
                        required>{{ old('reason') }}</textarea>

                    <small>

                        <span id="vi-reason-count">0</span>
                        / 1000 characters

                    </small>

                    @error('reason')

                        <span class="vi-field-error">

                            {{ $message }}

                        </span>

                    @enderror

                </div>


                {{-- LIVE ADJUSTMENT PREVIEW --}}

                <div class="vi-adjustment-preview"
                     aria-live="polite">

                    <h3>Projected inventory balance</h3>

                    <div class="vi-preview-row">

                        <span>Current physical stock</span>

                        <strong>
                            {{ number_format($variant->stock) }}
                        </strong>

                    </div>

                    <div class="vi-preview-row">

                        <span>Stock adjustment</span>

                        <strong id="vi-preview-change">

                            0

                        </strong>

                    </div>

                    <div class="vi-preview-row">

                        <span>New physical stock</span>

                        <strong id="vi-preview-physical">

                            {{ number_format($variant->stock) }}

                        </strong>

                    </div>

                    <div class="vi-preview-row">

                        <span>Reserved stock</span>

                        <strong class="vi-text-blue">

                            {{ number_format($variant->reserved_stock) }}

                        </strong>

                    </div>

                    <div class="vi-preview-row">

                        <span>New available stock</span>

                        <strong
                            id="vi-preview-available"
                            class="vi-text-green">

                            {{ number_format($available) }}

                        </strong>

                    </div>

                </div>


                {{-- INVALID ADJUSTMENT WARNING --}}

                <div
                    class="vi-adjustment-warning"
                    id="vi-adjustment-warning"
                    role="alert"
                    hidden>
                </div>


                {{-- CONFIRMATION --}}

                <label style="display: flex;
                              align-items: flex-start;
                              gap: 10px;
                              font-size: 12px;
                              line-height: 1.7;">

                    <input
                        type="checkbox"
                        id="vi-adjustment-confirm"
                        required
                        style="accent-color: #141414;
                               margin-top: 3px;">

                    <span>

                        I confirm that this adjustment
                        reflects the actual physical inventory
                        and understand that it will be
                        recorded in the movement history.

                    </span>

                </label>


                <button
                    type="submit"
                    id="vi-adjustment-submit"
                    class="vi-button vi-button-primary"
                    disabled>

                    <i data-lucide="check-circle"></i>

                    Confirm stock adjustment

                </button>

                <noscript>

                    <p>
                        Enable JavaScript to use the
                        stock adjustment interface.
                    </p>

                </noscript>

                <small style="color: var(--muted);
                              font-size: 11px;
                              line-height: 1.7;">

                    The projected balance is an estimate.
                    The server will validate the latest stock
                    and reservation quantities before
                    recording the adjustment.

                </small>

            </form>

        </section>

    </div>


    {{-- VARIANT MOVEMENT HISTORY --}}

    <section class="vi-panel">

        <div class="vi-panel-heading">

            <div>

                <h2>Stock movement history</h2>

                <p>
                    Recorded inventory transactions
                    for this specific variant.
                </p>

            </div>

            <span class="vi-result-count">

                {{ number_format($movements->total()) }}
                movements

            </span>

        </div>


        <div class="vi-table-wrapper">

            <table class="vi-table vi-movement-table">

                <thead>

                    <tr>

                        <th>Movement</th>

                        <th>Stock change</th>

                        <th>Physical balance</th>

                        <th>Reserved change</th>

                        <th>Reserved balance</th>

                        <th>Performed by</th>

                        <th>Reason</th>

                        <th>Date</th>

                    </tr>

                </thead>

                <tbody>

                    @forelse($movements as $movement)

                        <tr>

                            <td>

                                <span class="vi-movement-type">

                                    {{ $movement->type->label() }}

                                </span>

                                <span class="vi-movement-reference">

                                    Movement #{{ $movement->id }}

                                </span>

                            </td>


                            <td>

                                <strong class="vi-number {{
                                    $movement->stock_change > 0
                                        ? 'vi-text-green'
                                        : ($movement->stock_change < 0
                                            ? 'vi-text-red'
                                            : '')
                                }}">

                                    {{ $movement->stock_change > 0
                                        ? '+'
                                        : '' }}

                                    {{ number_format($movement->stock_change) }}

                                </strong>

                            </td>


                            <td class="vi-number">

                                {{ number_format($movement->stock_before) }}

                                →

                                {{ number_format($movement->stock_after) }}

                            </td>


                            <td class="vi-number vi-text-blue">

                                {{ $movement->reserved_change > 0
                                    ? '+'
                                    : '' }}

                                {{ number_format($movement->reserved_change) }}

                            </td>


                            <td class="vi-number">

                                {{ number_format($movement->reserved_before) }}

                                →

                                {{ number_format($movement->reserved_after) }}

                            </td>


                            <td>

                                <strong>

                                    {{ $movement->actor_name ?? 'System' }}

                                </strong>

                            </td>


                            <td>

                                <div class="vi-movement-reason">

                                    {{ $movement->reason ?? '—' }}

                                </div>

                            </td>


                            <td>

                                <div class="vi-movement-date">

                                    {{ $movement->created_at?->format('d M Y') }}

                                    <br>

                                    {{ $movement->created_at?->format('h:i A') }}

                                </div>

                            </td>

                        </tr>

                    @empty

                        <tr>

                            <td colspan="8">

                                <div class="vi-empty-state">

                                    <i data-lucide="history"></i>

                                    <h3>No movements recorded</h3>

                                    <p>
                                        Inventory transactions
                                        will appear here.
                                    </p>

                                </div>

                            </td>

                        </tr>

                    @endforelse

                </tbody>

            </table>

        </div>


        {{-- PAGINATION --}}

        @if($movements->hasPages())

            <div class="vi-pagination">

                <span>

                    Showing {{ $movements->firstItem() }}
                    – {{ $movements->lastItem() }}
                    of {{ $movements->total() }} movements

                </span>

                <div class="vi-pagination-actions">

                    @if($movements->onFirstPage())

                        <span class="vi-page-disabled">

                            Previous

                        </span>

                    @else

                        <a href="{{ $movements->previousPageUrl() }}">

                            <i data-lucide="chevron-left"></i>

                            Previous

                        </a>

                    @endif

                    <span class="vi-current-page">

                        {{ $movements->currentPage() }}

                        /

                        {{ $movements->lastPage() }}

                    </span>

                    @if($movements->hasMorePages())

                        <a href="{{ $movements->nextPageUrl() }}">

                            Next

                            <i data-lucide="chevron-right"></i>

                        </a>

                    @else

                        <span class="vi-page-disabled">

                            Next

                        </span>

                    @endif

                </div>

            </div>

        @endif

    </section>


    <div class="vi-security-notice">

        <i data-lucide="shield-check"></i>

        <div>

            <strong>Inventory accountability</strong>

            <p>
                Every stock adjustment records the previous
                balance, new balance, adjustment reason,
                responsible administrator and transaction date.
                Movement records cannot be edited or deleted
                through this interface.
            </p>

        </div>

    </div>

</div>

@endsection


@push('scripts')

    <script src="{{ asset('js/admin-inventory.js') }}"></script>

@endpush