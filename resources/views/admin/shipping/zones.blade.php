@extends('admin.layout')

@section('title', 'Shipping Zones & Rates')
@section('breadcrumb', 'Shipping Configuration')

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/admin-shipping.css') }}">
@endpush

@push('scripts')
    <script src="{{ asset('js/admin-shipping.js') }}" defer></script>
@endpush

@section('content')

<div class="vs-page">

    {{-- Page Header --}}

    <div class="vs-page-header">

        <div>
            <span class="vs-eyebrow">COMMERCE / SHIPPING</span>

            <h1>Shipping Zones & Rates</h1>

            <p>
                Configure delivery destinations, shipping prices
                and estimated delivery times.
            </p>
        </div>

        <a href="{{ route('admin.shipping.index') }}"
           class="vs-button vs-button-secondary">

            <i data-lucide="arrow-left"></i>
            Shipping Dashboard

        </a>

    </div>

    {{-- Navigation --}}

    <nav class="vs-navigation">

        <a href="{{ route('admin.shipping.index') }}">
            <i data-lucide="truck"></i>
            Shipments
        </a>

        <a href="{{ route('admin.shipping.zones') }}"
           class="vs-nav-active">

            <i data-lucide="map-pin"></i>
            Zones & Rates

        </a>

    </nav>

    {{-- Shipping Settings --}}

    <section class="vs-panel">

        <div class="vs-panel-header">

            <div>
                <h2>Delivery configuration</h2>
                <p>Control how customers pay for delivery.</p>
            </div>

            <span class="vs-badge {{ $shippingSettings['automatic_shipping_enabled'] ? 'vs-green' : 'vs-amber' }}">

                {{ $shippingSettings['automatic_shipping_enabled']
                    ? 'Automatic delivery'
                    : 'Manual delivery' }}

            </span>

        </div>

        <form method="POST"
              action="{{ route('admin.shipping.settings.update') }}"
              class="vs-panel-body vs-form">

            @csrf
            @method('PATCH')

            <div class="vs-mode-grid">

                <label class="vs-mode-option">

                    <input type="radio"
                           name="automatic_shipping_enabled"
                           value="0"
                           @checked(!$shippingSettings['automatic_shipping_enabled'])>

                    <div>

                        <strong>Manual delivery</strong>

                        <p>
                            Delivery charges are arranged separately
                            after the customer places an order.
                        </p>

                    </div>

                </label>

                <label class="vs-mode-option">

                    <input type="radio"
                           name="automatic_shipping_enabled"
                           value="1"
                           @checked($shippingSettings['automatic_shipping_enabled'])>

                    <div>

                        <strong>Automatic delivery</strong>

                        <p>
                            Calculate delivery fees and include them
                            in the customer's checkout total.
                        </p>

                    </div>

                </label>

            </div>

            <div class="vs-field">

                <label for="manual_shipping_message">
                    Manual delivery message
                </label>

                <textarea id="manual_shipping_message"
                          name="manual_shipping_message"
                          rows="3"
                          maxlength="2000"
                          required>{{ old('manual_shipping_message', $shippingSettings['manual_shipping_message']) }}</textarea>

                <small>
                    This message will be displayed during manual checkout.
                </small>

            </div>

            <div class="vs-notice">

                <i data-lucide="info"></i>

                <p>
                    Automatic shipping requires at least one active
                    shipping zone with an active location and an
                    unrestricted delivery rate.
                </p>

            </div>

            <div class="vs-form-actions">

                <button type="submit"
                        class="vs-button vs-button-primary">

                    <i data-lucide="save"></i>
                    Save delivery settings

                </button>

            </div>

        </form>

    </section>

    {{-- Create Shipping Zone --}}

    <details class="vs-panel vs-expandable">

        <summary class="vs-panel-header">

            <div>

                <h2>Create shipping zone</h2>

                <p>
                    Add a new domestic or international delivery region.
                </p>

            </div>

            <span class="vs-expand-icon">
                <i data-lucide="plus"></i>
            </span>

        </summary>

        <form method="POST"
              action="{{ route('admin.shipping.zones.store') }}"
              class="vs-panel-body vs-form">

            @csrf

            <div class="vs-form-grid">

                <div class="vs-field">

                    <label>Zone name</label>

                    <input type="text"
                           name="name"
                           maxlength="150"
                           placeholder="e.g. Lagos Mainland"
                           required>

                </div>

                <div class="vs-field">

                    <label>Slug — optional</label>

                    <input type="text"
                           name="slug"
                           maxlength="150"
                           placeholder="Automatically generated">

                </div>

                <div class="vs-field">

                    <label>Priority</label>

                    <input type="number"
                           name="priority"
                           value="100"
                           min="0"
                           max="100000"
                           required>

                    <small>
                        Higher priority wins between equally specific zones.
                    </small>

                </div>

                <div class="vs-field vs-full-width">

                    <label>Description</label>

                    <textarea name="description"
                              rows="2"
                              maxlength="2000"
                              placeholder="Describe this delivery region"></textarea>

                </div>

            </div>

            <div class="vs-form-actions">

                <button type="submit"
                        class="vs-button vs-button-primary">

                    <i data-lucide="plus"></i>
                    Create shipping zone

                </button>

            </div>

        </form>

    </details>

    {{-- Zone Filters --}}

    <section class="vs-panel">

        <div class="vs-panel-header">

            <div>

                <h2>Shipping zones</h2>

                <p>
                    {{ $zones->total() }} matching shipping zones
                </p>

            </div>

        </div>

        <form method="GET"
              action="{{ route('admin.shipping.zones') }}"
              class="vs-panel-body vs-filter-form">

            <div class="vs-field">

                <label>Search zones</label>

                <input type="search"
                       name="search"
                       maxlength="150"
                       value="{{ $filters['search'] ?? '' }}"
                       placeholder="Search by zone name">

            </div>

            <div class="vs-field">

                <label>Status</label>

                <select name="status">

                    <option value="">All statuses</option>

                    <option value="active"
                        @selected(($filters['status'] ?? '') === 'active')>
                        Active
                    </option>

                    <option value="inactive"
                        @selected(($filters['status'] ?? '') === 'inactive')>
                        Inactive
                    </option>

                </select>

            </div>

            <div class="vs-filter-actions">

                <button type="submit"
                        class="vs-button vs-button-primary">

                    <i data-lucide="search"></i>
                    Search

                </button>

                <a href="{{ route('admin.shipping.zones') }}"
                   class="vs-button vs-button-secondary">

                    Clear

                </a>

            </div>

        </form>

    </section>

    {{-- Shipping Zone Cards --}}

    @forelse($zones as $zone)

        <details class="vs-panel vs-zone-card vs-expandable">

            <summary class="vs-zone-header">

                <div class="vs-zone-identity">

                    <div class="vs-zone-icon">
                        <i data-lucide="map-pin"></i>
                    </div>

                    <div>

                        <div class="vs-zone-title">

                            <h3>{{ $zone->name }}</h3>

                            <span class="vs-badge {{ $zone->is_active ? 'vs-green' : 'vs-neutral' }}">

                                {{ $zone->is_active ? 'Active' : 'Inactive' }}

                            </span>

                        </div>

                        <p>{{ $zone->description ?: 'No description provided.' }}</p>

                    </div>

                </div>

                <div class="vs-zone-meta">

                    <span>
                        {{ $zone->active_locations_count }}/{{ $zone->locations_count }}
                        locations
                    </span>

                    <span>
                        {{ $zone->active_rates_count }}/{{ $zone->rates_count }}
                        rates
                    </span>

                    <span>
                        Priority {{ $zone->priority }}
                    </span>

                    <i data-lucide="chevron-down"
                       class="vs-chevron"></i>

                </div>

            </summary>

            <div class="vs-zone-content">

                {{-- Zone Status --}}

                <div class="vs-zone-toolbar">

                    <div>

                        <strong>Zone availability</strong>

                        <p>
                            {{ $zone->is_active
                                ? 'This zone is available when automatic shipping is enabled.'
                                : 'This zone is not available during checkout.' }}
                        </p>

                    </div>

                    <form method="POST"
                          action="{{ route('admin.shipping.zones.status', $zone) }}"
                          data-confirm="{{ $zone->is_active ? 'Deactivate this shipping zone?' : 'Activate this shipping zone?' }}">

                        @csrf
                        @method('PATCH')

                        <input type="hidden"
                               name="is_active"
                               value="{{ $zone->is_active ? '0' : '1' }}">

                        <button type="submit"
                                class="vs-button {{ $zone->is_active ? 'vs-button-danger' : 'vs-button-primary' }}">

                            {{ $zone->is_active ? 'Deactivate zone' : 'Activate zone' }}

                        </button>

                    </form>

                </div>

                {{-- Edit Zone --}}

                <details class="vs-inner-panel vs-expandable">

                    <summary>

                        <span>
                            <i data-lucide="pencil"></i>
                            Edit zone information
                        </span>

                        <i data-lucide="chevron-down"
                           class="vs-chevron"></i>

                    </summary>

                    <form method="POST"
                          action="{{ route('admin.shipping.zones.update', $zone) }}"
                          class="vs-inner-body vs-form">

                        @csrf
                        @method('PATCH')

                        <div class="vs-form-grid">

                            <div class="vs-field">

                                <label>Zone name</label>

                                <input name="name"
                                       value="{{ $zone->name }}"
                                       maxlength="150"
                                       required>

                            </div>

                            <div class="vs-field">

                                <label>Slug</label>

                                <input name="slug"
                                       value="{{ $zone->slug }}"
                                       maxlength="150">

                            </div>

                            <div class="vs-field">

                                <label>Priority</label>

                                <input type="number"
                                       name="priority"
                                       value="{{ $zone->priority }}"
                                       min="0"
                                       max="100000"
                                       required>

                            </div>

                            <div class="vs-field vs-full-width">

                                <label>Description</label>

                                <textarea name="description"
                                          maxlength="2000"
                                          rows="2">{{ $zone->description }}</textarea>

                            </div>

                        </div>

                        <button type="submit"
                                class="vs-button vs-button-primary">

                            Save zone information

                        </button>

                    </form>

                </details>

                {{-- Shipping Locations --}}

                <section class="vs-section">

                    <div class="vs-section-header">

                        <div>

                            <h3>Delivery locations</h3>

                            <p>
                                Countries, states and cities covered by this zone.
                            </p>

                        </div>

                    </div>

                    <div class="vs-table-wrapper">

                        <table class="vs-table">

                            <thead>

                                <tr>

                                    <th>Country</th>
                                    <th>State / Region</th>
                                    <th>City</th>
                                    <th>Status</th>
                                    <th>Action</th>

                                </tr>

                            </thead>

                            <tbody>

                                @forelse($zone->locations as $location)

                                    <tr>

                                        <td>
                                            <strong>{{ $location->country_code }}</strong>
                                        </td>

                                        <td>
                                            {{ $location->state ? mb_convert_case($location->state, MB_CASE_TITLE, 'UTF-8') : 'All regions' }}
                                        </td>

                                        <td>
                                            {{ $location->city ? mb_convert_case($location->city, MB_CASE_TITLE, 'UTF-8') : 'All cities' }}
                                        </td>

                                        <td>

                                            <span class="vs-badge {{ $location->is_active ? 'vs-green' : 'vs-neutral' }}">

                                                {{ $location->is_active ? 'Active' : 'Inactive' }}

                                            </span>

                                        </td>

                                        <td>

                                            <form method="POST"
                                                  action="{{ route('admin.shipping.locations.status', [$zone, $location]) }}"
                                                  data-confirm="Change the availability of this delivery location?">

                                                @csrf
                                                @method('PATCH')

                                                <input type="hidden"
                                                       name="is_active"
                                                       value="{{ $location->is_active ? '0' : '1' }}">

                                                <button type="submit"
                                                        class="vs-button vs-button-small vs-button-secondary">

                                                    {{ $location->is_active ? 'Deactivate' : 'Activate' }}

                                                </button>

                                            </form>

                                        </td>

                                    </tr>

                                @empty

                                    <tr>
                                        <td colspan="5"
                                            class="vs-empty">

                                            No delivery locations configured.

                                        </td>
                                    </tr>

                                @endforelse

                            </tbody>

                        </table>

                    </div>

                    {{-- Add Location --}}

                    <details class="vs-inner-panel vs-expandable">

                        <summary>

                            <span>
                                <i data-lucide="plus"></i>
                                Add delivery location
                            </span>

                            <i data-lucide="chevron-down"
                               class="vs-chevron"></i>

                        </summary>

                        <form method="POST"
                              action="{{ route('admin.shipping.locations.store', $zone) }}"
                              class="vs-inner-body vs-form">

                            @csrf

                            <div class="vs-form-grid vs-three-columns">

                                <div class="vs-field">

                                    <label>Country code</label>

                                    <input name="country_code"
                                           value="NG"
                                           maxlength="2"
                                           minlength="2"
                                           pattern="[A-Za-z]{2}"
                                           class="vs-country-code"
                                           required>

                                    <small>NG, GB, US, CA, etc.</small>

                                </div>

                                <div class="vs-field">

                                    <label>State / Region</label>

                                    <input name="state"
                                           maxlength="100"
                                           placeholder="All regions">

                                </div>

                                <div class="vs-field">

                                    <label>City</label>

                                    <input name="city"
                                           maxlength="100"
                                           placeholder="All cities">

                                </div>

                            </div>

                            <button type="submit"
                                    class="vs-button vs-button-primary">

                                Add location

                            </button>

                        </form>

                    </details>

                </section>

                {{-- Shipping Rates --}}

                <section class="vs-section">

                    <div class="vs-section-header">

                        <div>

                            <h3>Delivery rates</h3>

                            <p>
                                Configure shipping prices and delivery methods.
                            </p>

                        </div>

                    </div>

                    <div class="vs-rate-grid">

                        @forelse($zone->rates as $rate)

                            <article class="vs-rate-card">

                                <div class="vs-rate-header">

                                    <div class="vs-rate-icon">
                                        <i data-lucide="truck"></i>
                                    </div>

                                    <span class="vs-badge {{ $rate->is_active ? 'vs-green' : 'vs-neutral' }}">

                                        {{ $rate->is_active ? 'Active' : 'Inactive' }}

                                    </span>

                                </div>

                                <h4>{{ $rate->name }}</h4>

                                <div class="vs-rate-price">

                                    {{ $rate->amount_minor === 0
                                        ? 'Free delivery'
                                        : $rate->amount_formatted }}

                                </div>

                                <p class="vs-rate-description">

                                    {{ $rate->description ?: 'No description provided.' }}

                                </p>

                                <div class="vs-rate-information">

                                    <div>

                                        <span>Delivery estimate</span>

                                        <strong>
                                            {{ $rate->delivery_estimate ?: 'Not specified' }}
                                        </strong>

                                    </div>

                                    <div>

                                        <span>Minimum order</span>

                                        <strong>

                                            {{ $rate->minimum_order_minor === null
                                                ? 'None'
                                                : '₦' . number_format($rate->minimum_order_minor / 100, 2) }}

                                        </strong>

                                    </div>

                                    <div>

                                        <span>Maximum order</span>

                                        <strong>

                                            {{ $rate->maximum_order_minor === null
                                                ? 'None'
                                                : '₦' . number_format($rate->maximum_order_minor / 100, 2) }}

                                        </strong>

                                    </div>

                                </div>

                                <form method="POST"
                                      action="{{ route('admin.shipping.rates.status', [$zone, $rate]) }}"
                                      data-confirm="Change the availability of this delivery rate?">

                                    @csrf
                                    @method('PATCH')

                                    <input type="hidden"
                                           name="is_active"
                                           value="{{ $rate->is_active ? '0' : '1' }}">

                                    <button type="submit"
                                            class="vs-button vs-button-secondary vs-button-block">

                                        {{ $rate->is_active ? 'Deactivate rate' : 'Activate rate' }}

                                    </button>

                                </form>

                                {{-- Edit Rate --}}

                                <details class="vs-inner-panel vs-expandable">

                                    <summary>

                                        <span>
                                            <i data-lucide="pencil"></i>
                                            Edit delivery rate
                                        </span>

                                        <i data-lucide="chevron-down"
                                           class="vs-chevron"></i>

                                    </summary>

                                    <form method="POST"
                                          action="{{ route('admin.shipping.rates.update', [$zone, $rate]) }}"
                                          class="vs-inner-body vs-form vs-rate-form">

                                        @csrf
                                        @method('PATCH')

                                        <div class="vs-field">

                                            <label>Rate name</label>

                                            <input name="name"
                                                   value="{{ $rate->name }}"
                                                   maxlength="100"
                                                   required>

                                        </div>

                                        <div class="vs-field">

                                            <label>Rate code</label>

                                            <input name="code"
                                                   value="{{ $rate->code }}"
                                                   maxlength="100">

                                        </div>

                                        <div class="vs-field">

                                            <label>Delivery fee (₦)</label>

                                            <input type="number"
                                                   name="amount"
                                                   value="{{ number_format($rate->amount_minor / 100, 2, '.', '') }}"
                                                   min="0"
                                                   max="999999999.99"
                                                   step="0.01"
                                                   required>

                                        </div>

                                        <div class="vs-field">

                                            <label>Description</label>

                                            <textarea name="description"
                                                      rows="2"
                                                      maxlength="2000">{{ $rate->description }}</textarea>

                                        </div>

                                        <div class="vs-form-grid">

                                            <div class="vs-field">

                                                <label>Min. order (₦)</label>

                                                <input type="number"
                                                       name="minimum_order"
                                                       min="0"
                                                       max="999999999.99"
                                                       step="0.01"
                                                       value="{{ $rate->minimum_order_minor === null ? '' : number_format($rate->minimum_order_minor / 100, 2, '.', '') }}">

                                            </div>

                                            <div class="vs-field">

                                                <label>Max. order (₦)</label>

                                                <input type="number"
                                                       name="maximum_order"
                                                       min="0"
                                                       max="999999999.99"
                                                       step="0.01"
                                                       value="{{ $rate->maximum_order_minor === null ? '' : number_format($rate->maximum_order_minor / 100, 2, '.', '') }}">

                                            </div>

                                            <div class="vs-field">

                                                <label>Min. delivery days</label>

                                                <input type="number"
                                                       name="delivery_days_min"
                                                       value="{{ $rate->delivery_days_min }}"
                                                       min="0"
                                                       max="365">

                                            </div>

                                            <div class="vs-field">

                                                <label>Max. delivery days</label>

                                                <input type="number"
                                                       name="delivery_days_max"
                                                       value="{{ $rate->delivery_days_max }}"
                                                       min="0"
                                                       max="365">

                                            </div>

                                        </div>

                                        <div class="vs-field">

                                            <label>Display order</label>

                                            <input type="number"
                                                   name="sort_order"
                                                   value="{{ $rate->sort_order }}"
                                                   min="0"
                                                   max="100000"
                                                   required>

                                        </div>

                                        <button type="submit"
                                                class="vs-button vs-button-primary">

                                            Save delivery rate

                                        </button>

                                    </form>

                                </details>

                            </article>

                        @empty

                            <div class="vs-empty vs-full-width">

                                <i data-lucide="package-open"></i>

                                <h4>No delivery rates yet</h4>

                                <p>
                                    Create a delivery rate before activating this zone.
                                </p>

                            </div>

                        @endforelse

                    </div>

                    {{-- Create Rate --}}

                    <details class="vs-inner-panel vs-expandable">

                        <summary>

                            <span>

                                <i data-lucide="plus"></i>
                                Create delivery rate

                            </span>

                            <i data-lucide="chevron-down"
                               class="vs-chevron"></i>

                        </summary>

                        <form method="POST"
                              action="{{ route('admin.shipping.rates.store', $zone) }}"
                              class="vs-inner-body vs-form vs-rate-form">

                            @csrf

                            <div class="vs-form-grid">

                                <div class="vs-field">

                                    <label>Delivery method name</label>

                                    <input name="name"
                                           maxlength="100"
                                           placeholder="Standard delivery"
                                           required>

                                </div>

                                <div class="vs-field">

                                    <label>Rate code — optional</label>

                                    <input name="code"
                                           maxlength="100"
                                           placeholder="Automatically generated">

                                </div>

                                <div class="vs-field">

                                    <label>Delivery fee (₦)</label>

                                    <input type="number"
                                           name="amount"
                                           min="0"
                                           max="999999999.99"
                                           step="0.01"
                                           placeholder="2500.00"
                                           required>

                                    <small>Enter 0 for free delivery.</small>

                                </div>

                                <div class="vs-field">

                                    <label>Display order</label>

                                    <input type="number"
                                           name="sort_order"
                                           value="0"
                                           min="0"
                                           max="100000"
                                           required>

                                </div>

                                <div class="vs-field">

                                    <label>Minimum order (₦)</label>

                                    <input type="number"
                                           name="minimum_order"
                                           min="0"
                                           max="999999999.99"
                                           step="0.01"
                                           placeholder="No minimum">

                                </div>

                                <div class="vs-field">

                                    <label>Maximum order (₦)</label>

                                    <input type="number"
                                           name="maximum_order"
                                           min="0"
                                           max="999999999.99"
                                           step="0.01"
                                           placeholder="No maximum">

                                </div>

                                <div class="vs-field">

                                    <label>Minimum delivery days</label>

                                    <input type="number"
                                           name="delivery_days_min"
                                           min="0"
                                           max="365"
                                           placeholder="2">

                                </div>

                                <div class="vs-field">

                                    <label>Maximum delivery days</label>

                                    <input type="number"
                                           name="delivery_days_max"
                                           min="0"
                                           max="365"
                                           placeholder="5">

                                </div>

                                <div class="vs-field vs-full-width">

                                    <label>Description</label>

                                    <textarea name="description"
                                              rows="2"
                                              maxlength="2000"
                                              placeholder="Additional delivery information"></textarea>

                                </div>

                            </div>

                            <button type="submit"
                                    class="vs-button vs-button-primary">

                                <i data-lucide="plus"></i>
                                Create delivery rate

                            </button>

                        </form>

                    </details>

                </section>

            </div>

        </details>

    @empty

        <div class="vs-panel vs-empty">

            <i data-lucide="map"></i>

            <h3>No shipping zones found</h3>

            <p>Create a shipping zone or change your search filters.</p>

        </div>

    @endforelse

    {{-- Pagination --}}

    @if($zones->hasPages())

        <div class="vs-pagination">
            {{ $zones->links() }}
        </div>

    @endif

    {{-- Security Notice --}}

    <div class="vs-notice">

        <i data-lucide="shield-check"></i>

        <p>
            Shipping configuration changes are recorded in the
            administrator activity log. Updating delivery prices
            does not modify previously placed orders.
        </p>

    </div>

</div>

@endsection