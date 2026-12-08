@extends('admin.layout')

@section('title', 'Products')
@section('breadcrumb', 'Products')

@push('styles')
    <link rel="stylesheet"
          href="{{ asset('css/admin-products.css') }}">
@endpush

@section('content')

<div class="vp-page">

    <div class="va-page-heading">

        <div>

            <span class="va-eyebrow">
                COMMERCE / CATALOGUE
            </span>

            <h1>Product catalogue.</h1>

            <p>
                Manage your collections, products,
                pricing and fashion inventory.
            </p>

        </div>

        <a href="{{ route('admin.products.create') }}"
           class="va-button"
           data-loader-message="Opening product editor...">

            <i data-lucide="plus"></i>
            Add product

        </a>

    </div>

    <div class="va-stat-grid">

        @foreach([
            ['Total products', 'shirt', $statistics['total']],
            ['Published', 'check-circle', $statistics['active']],
            ['Unpublished', 'archive', $statistics['inactive']],
            ['Product variants', 'layers', $statistics['variants']],
        ] as [$label, $icon, $value])

            <div class="va-stat-card">

                <div class="va-stat-top">

                    <span>{{ $label }}</span>

                    <div class="va-stat-icon">
                        <i data-lucide="{{ $icon }}"></i>
                    </div>

                </div>

                <h2>{{ number_format($value) }}</h2>

            </div>

        @endforeach

    </div>

    <section class="va-panel">

        <div class="va-panel-heading">

            <div>
                <h2>All products</h2>
                <p>Your complete VTB product catalogue.</p>
            </div>

            <span class="va-period">
                {{ $products->total() }} products
            </span>

        </div>

        <form method="GET"
              action="{{ route('admin.products.index') }}"
              class="vp-filters"
              data-loader-message="Searching catalogue...">

            <div class="vp-search">

                <i data-lucide="search"></i>

                <input type="search"
                       name="search"
                       placeholder="Search name or SKU..."
                       value="{{ request('search') }}">

            </div>

            <select name="category">

                <option value="">All categories</option>

                @foreach($categories as $category)

                    <option value="{{ $category->id }}"
                        @selected(request('category') == $category->id)>

                        {{ $category->name }}

                    </option>

                @endforeach

            </select>

            <select name="status">

                <option value="">All statuses</option>

                <option value="active"
                    @selected(request('status') === 'active')>
                    Published
                </option>

                <option value="inactive"
                    @selected(request('status') === 'inactive')>
                    Unpublished
                </option>

            </select>

            <button class="va-button" type="submit">
                <i data-lucide="list-filter"></i>
                Filter
            </button>

            <a href="{{ route('admin.products.index') }}"
               class="va-button va-button-outline">
                Reset
            </a>

        </form>

        <div class="va-table-wrapper">

            <table class="va-table vp-table">

                <thead>

                    <tr>
                        <th>Product</th>
                        <th>Category</th>
                        <th>Price</th>
                        <th>Variants</th>
                        <th>Available</th>
                        <th>Reserved</th>
                        <th>Status</th>
                        <th>Actions</th>
                    </tr>

                </thead>

                <tbody>

                    @forelse($products as $product)

                        @php
                            $available = max(
                                0,
                                (int) $product->physical_stock
                                - (int) $product->reserved_quantity
                            );
                        @endphp

                        <tr>

                            <td>

                                <div class="vp-product-record">

                                    <div class="vp-product-image">

                                        @if($product->primaryImage)

                                            <img
                                                src="{{ $product->primaryImage->thumbnail_url }}"
                                                alt="{{ $product->name }}"
                                                loading="lazy">

                                        @else

                                            <i data-lucide="shirt"></i>

                                        @endif

                                    </div>

                                    <div>

                                        <strong>
                                            {{ $product->name }}
                                        </strong>

                                        <small>
                                            {{ $product->sku }}
                                        </small>

                                        @if($product->is_featured)

                                            <span class="vp-featured">
                                                Featured
                                            </span>

                                        @endif

                                    </div>

                                </div>

                            </td>

                            <td>
                                {{ $product->category?->name ?? '—' }}
                            </td>

                            <td>

                                <strong>
                                    ₦{{ number_format($product->current_price, 2) }}
                                </strong>

                                @if($product->sale_price)

                                    <del class="vp-old-price">
                                        ₦{{ number_format($product->price, 2) }}
                                    </del>

                                @endif

                            </td>

                            <td>{{ $product->variants_count }}</td>

                            <td>

                                <span class="va-status {{ $available > 0 ? 'green' : 'red' }}">

                                    {{ $available }}

                                </span>

                            </td>

                            <td>
                                {{ (int) $product->reserved_quantity }}
                            </td>

                            <td>

                                <span class="va-status {{ $product->is_active ? 'green' : 'neutral' }}">

                                    {{ $product->is_active ? 'Published' : 'Unpublished' }}

                                </span>

                            </td>

                            <td>

                                <div class="vp-actions">

                                    <a href="{{ route('admin.products.edit', $product) }}"
                                       class="vp-icon-button"
                                       aria-label="Edit product"
                                       title="Edit product">

                                        <i data-lucide="pencil"></i>

                                    </a>

                                    <form method="POST"
                                          action="{{ route('admin.products.status', $product) }}"
                                          data-loader-message="{{ $product->is_active ? 'Archiving product...' : 'Publishing product...' }}"
                                          onsubmit="return confirm('Change this product publication status?')">

                                        @csrf
                                        @method('PATCH')

                                        <input type="hidden"
                                               name="is_active"
                                               value="{{ $product->is_active ? 0 : 1 }}">

                                        <button type="submit"
                                                class="vp-icon-button"
                                                title="{{ $product->is_active ? 'Archive' : 'Publish' }}"
                                                aria-label="{{ $product->is_active ? 'Archive product' : 'Publish product' }}">

                                            <i data-lucide="{{ $product->is_active ? 'archive' : 'check-circle' }}"></i>

                                        </button>

                                    </form>

                                </div>

                            </td>

                        </tr>

                    @empty

                        <tr>

                            <td colspan="8" class="va-empty">

                                <i data-lucide="package-open"></i>

                                <h3>No products found</h3>

                                <p>
                                    Create a product or change
                                    your search filters.
                                </p>

                            </td>

                        </tr>

                    @endforelse

                </tbody>

            </table>

        </div>

        <div class="vp-pagination">

            {{ $products->links() }}

        </div>

    </section>

</div>

@endsection