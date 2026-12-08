@extends('admin.layout')

@php
    $isCollection = $module === 'collections';
    $singular = $isCollection ? 'Collection' : 'Category';
    $plural = $isCollection ? 'Collections' : 'Categories';
    $routePrefix = 'admin.' . $module;
@endphp

@section('title', $plural)

@push('styles')
    <link rel="stylesheet"
          href="{{ asset('css/admin-catalogue.css') }}">
@endpush

@section('content')

<div class="vc-page">

    <div class="vc-heading">
        <div>
            <span class="vc-eyebrow">COMMERCE / CATALOGUE</span>

            <h1>{{ $plural }}</h1>

            <p>
                {{ $isCollection
                    ? 'Curate seasonal releases and signature collections.'
                    : 'Organize your products into meaningful categories.' }}
            </p>
        </div>

        <a href="{{ route($routePrefix . '.create') }}"
           class="vc-button vc-button-primary">
            <i data-lucide="plus"></i>
            New {{ strtolower($singular) }}
        </a>
    </div>

    <nav class="vc-tabs" aria-label="Catalogue navigation">

        <a href="{{ route('admin.categories.index') }}"
           class="{{ !$isCollection ? 'active' : '' }}">
            <i data-lucide="layout-grid"></i>
            Categories
        </a>

        <a href="{{ route('admin.collections.index') }}"
           class="{{ $isCollection ? 'active' : '' }}">
            <i data-lucide="layers"></i>
            Collections
        </a>

    </nav>

    <div class="vc-statistics">

        <div class="vc-stat">
            <div class="vc-stat-icon">
                <i data-lucide="layers"></i>
            </div>
            <span>Total {{ strtolower($plural) }}</span>
            <strong>{{ number_format($statistics['total']) }}</strong>
            <small>All catalogue records</small>
        </div>

        <div class="vc-stat">
            <div class="vc-stat-icon">
                <i data-lucide="eye"></i>
            </div>
            <span>Active</span>
            <strong>{{ number_format($statistics['active']) }}</strong>
            <small>Enabled records</small>
        </div>

        <div class="vc-stat">
            <div class="vc-stat-icon">
                <i data-lucide="eye-off"></i>
            </div>
            <span>Inactive</span>
            <strong>{{ number_format($statistics['inactive']) }}</strong>
            <small>Disabled records</small>
        </div>

    </div>

    <section class="vc-panel">

        <div class="vc-panel-header">

            <div>
                <h2>All {{ strtolower($plural) }}</h2>
                <p>Manage your catalogue structure.</p>
            </div>

            <form method="GET"
                  action="{{ route($routePrefix . '.index') }}"
                  class="vc-search">

                <div class="vc-search-field">
                    <i data-lucide="search"></i>

                    <input type="search"
                           name="search"
                           value="{{ $search }}"
                           maxlength="100"
                           placeholder="Search {{ strtolower($plural) }}..."
                           aria-label="Search catalogue">
                </div>

                <button type="submit"
                        class="vc-button vc-button-secondary">
                    Search
                </button>

                @if($search !== '')
                    <a href="{{ route($routePrefix . '.index') }}"
                       class="vc-button vc-button-secondary">
                        Clear
                    </a>
                @endif

            </form>

        </div>

        <div class="vc-table-wrap">

            <table class="vc-table">

                <thead>
                    <tr>
                        <th>{{ $singular }}</th>
                        <th>Products</th>

                        @if($isCollection)
                            <th>Featured</th>
                            <th>Order</th>
                        @endif

                        <th>Status</th>
                        <th>Last updated</th>
                        <th>Actions</th>
                    </tr>
                </thead>

                <tbody>

                    @forelse($records as $record)

                        @php
                            $image = $record->image;

                            $imageUrl = !$image
                                ? null
                                : (
                                    \Illuminate\Support\Str::startsWith(
                                        $image,
                                        ['https://', 'http://']
                                    )
                                    ? $image
                                    : (
                                        str_starts_with($image, 'images/')
                                        ? asset($image)
                                        : \Illuminate\Support\Facades\Storage::disk('public')->url($image)
                                    )
                                );
                        @endphp

                        <tr>
                            <td>
                                <div class="vc-record">

                                    <div class="vc-record-image">

                                        @if($imageUrl)
                                            <img src="{{ $imageUrl }}"
                                                 alt="{{ $record->name }}"
                                                 loading="lazy"
                                                 decoding="async">
                                        @else
                                            <i data-lucide="image"></i>
                                        @endif

                                    </div>

                                    <div>
                                        <strong>{{ $record->name }}</strong>
                                        <small>{{ $record->slug }}</small>
                                    </div>

                                </div>
                            </td>

                            <td>
                                {{ number_format($record->products_count) }}
                            </td>

                            @if($isCollection)
                                <td>
                                    {{ $record->is_featured ? 'Yes' : 'No' }}
                                </td>
                                <td>{{ $record->sort_order }}</td>
                            @endif

                            <td>
                                <span class="vc-status {{ $record->is_active ? 'active' : 'inactive' }}">
                                    <span></span>
                                    {{ $record->is_active ? 'Active' : 'Inactive' }}
                                </span>
                            </td>

                            <td>
                                {{ $record->updated_at?->format('d M Y') ?? '—' }}
                            </td>

                            <td>
                                <a href="{{ route($routePrefix . '.edit', $record) }}"
                                   class="vc-icon-button"
                                   aria-label="Edit {{ $record->name }}"
                                   title="Edit">
                                    <i data-lucide="square-pen"></i>
                                </a>
                            </td>
                        </tr>

                    @empty

                        <tr>
                            <td colspan="{{ $isCollection ? 7 : 5 }}">

                                <div class="vc-empty">
                                    <i data-lucide="layers"></i>

                                    <h3>No {{ strtolower($plural) }} found</h3>

                                    <p>
                                        {{ $search
                                            ? 'Try another search term.'
                                            : 'Create your first catalogue record to get started.' }}
                                    </p>

                                    <a href="{{ route($routePrefix . '.create') }}"
                                       class="vc-button vc-button-primary">
                                        Create {{ strtolower($singular) }}
                                    </a>
                                </div>

                            </td>
                        </tr>

                    @endforelse

                </tbody>

            </table>

        </div>

        @if($records->hasPages())
            <div class="vc-pagination">

                <span>
                    Showing {{ $records->firstItem() }}
                    – {{ $records->lastItem() }}
                    of {{ $records->total() }}
                </span>

                <div>

                    @if($records->previousPageUrl())
                        <a class="vc-button vc-button-secondary"
                           href="{{ $records->previousPageUrl() }}">
                            Previous
                        </a>
                    @endif

                    @if($records->nextPageUrl())
                        <a class="vc-button vc-button-secondary"
                           href="{{ $records->nextPageUrl() }}">
                            Next
                        </a>
                    @endif

                </div>

            </div>
        @endif

    </section>

</div>

@endsection