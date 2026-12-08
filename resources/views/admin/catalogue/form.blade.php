@extends('admin.layout')

@php
    $isCollection = $module === 'collections';
    $singular = $isCollection ? 'Collection' : 'Category';
    $plural = $isCollection ? 'Collections' : 'Categories';
    $routePrefix = 'admin.' . $module;
    $editing = $record->exists;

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

@section('title', ($editing ? 'Edit ' : 'Create ') . $singular)

@push('styles')
    <link rel="stylesheet"
          href="{{ asset('css/admin-catalogue.css') }}">
@endpush

@section('content')

<div class="vc-page">

    <a href="{{ route($routePrefix . '.index') }}"
       class="vc-back">
        <i data-lucide="arrow-left"></i>
        Back to {{ strtolower($plural) }}
    </a>

    <div class="vc-heading">
        <div>
            <span class="vc-eyebrow">COMMERCE / CATALOGUE</span>

            <h1>
                {{ $editing ? 'Edit' : 'Create' }}
                {{ strtolower($singular) }}
            </h1>

            <p>
                Configure your {{ strtolower($singular) }}
                information and visibility.
            </p>
        </div>
    </div>

    @if($errors->any())
        <div class="vc-errors">
            <strong>Please review the following:</strong>

            <ul>
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <form method="POST"
          enctype="multipart/form-data"
          id="vc-catalogue-form"
          action="{{ $editing
              ? route($routePrefix . '.update', $record)
              : route($routePrefix . '.store') }}">

        @csrf

        @if($editing)
            @method('PUT')
        @endif

        <div class="vc-form-layout">

            <div class="vc-form-main">

                <section class="vc-panel">

                    <div class="vc-section-heading">
                        <h2>General information</h2>
                        <p>Basic details for your catalogue.</p>
                    </div>

                    <div class="vc-form-body">

                        <div class="vc-field">
                            <label for="vc-name">
                                {{ $singular }} name *
                            </label>

                            <input type="text"
                                   id="vc-name"
                                   name="name"
                                   value="{{ old('name', $record->name) }}"
                                   maxlength="255"
                                   placeholder="{{ $isCollection ? 'Signature Collection' : 'T-Shirts' }}"
                                   required>
                        </div>

                        <div class="vc-field">
                            <label for="vc-slug">URL slug</label>

                            <input type="text"
                                   id="vc-slug"
                                   name="slug"
                                   value="{{ old('slug', $record->slug) }}"
                                   maxlength="255"
                                   placeholder="automatically-generated"
                                   data-auto-slug="{{ $editing || old('slug') ? 'false' : 'true' }}">

                            <small>
                                Leave blank to generate from the name.
                                Changing an existing slug may affect old links.
                            </small>
                        </div>

                        <div class="vc-field">
                            <label for="vc-description">Description</label>

                            <textarea id="vc-description"
                                      name="description"
                                      rows="6"
                                      maxlength="10000"
                                      placeholder="Describe this {{ strtolower($singular) }}...">{{ old('description', $record->description) }}</textarea>
                        </div>

                    </div>

                </section>

                @if($isCollection)

                    <section class="vc-panel">

                        <div class="vc-section-heading">
                            <h2>Search engine optimization</h2>
                            <p>Prepare collection metadata for search engines.</p>
                        </div>

                        <div class="vc-form-body">

                            <div class="vc-field">
                                <label for="vc-meta-title">Meta title</label>

                                <input type="text"
                                       id="vc-meta-title"
                                       name="meta_title"
                                       maxlength="255"
                                       value="{{ old('meta_title', $record->meta_title) }}"
                                       placeholder="Collection title">

                                <small>
                                    Aim for approximately 50–60 characters.
                                </small>
                            </div>

                            <div class="vc-field">
                                <label for="vc-meta-description">
                                    Meta description
                                </label>

                                <textarea id="vc-meta-description"
                                          name="meta_description"
                                          maxlength="500"
                                          rows="4"
                                          placeholder="A short description for search results...">{{ old('meta_description', $record->meta_description) }}</textarea>

                                <small>
                                    Aim for approximately 150–160 characters.
                                </small>
                            </div>

                        </div>

                    </section>

                @endif

            </div>

            <aside class="vc-form-aside">

                <section class="vc-panel">

                    <div class="vc-section-heading">
                        <h2>Cover image</h2>
                        <p>Upload a high-quality photograph.</p>
                    </div>

                    <div class="vc-form-body">

                        <label class="vc-upload"
                               for="vc-image-input">

                            <div class="vc-image-preview">

                                <img id="vc-preview-image"
                                     @if($imageUrl)
                                         src="{{ $imageUrl }}"
                                     @else
                                         hidden
                                     @endif
                                     alt="Cover image preview">

                                <div id="vc-upload-placeholder"
                                     @if($imageUrl) hidden @endif>

                                    <i data-lucide="image-plus"></i>
                                    <strong>Choose an image</strong>
                                    <small>JPEG, PNG or WebP</small>

                                </div>

                            </div>

                            <input type="file"
                                   id="vc-image-input"
                                   name="image"
                                   accept="image/jpeg,image/png,image/webp">

                        </label>

                        <p id="vc-image-filename"
                           class="vc-file-name"></p>

                        <div class="vc-image-notice">
                            <i data-lucide="zap"></i>

                            <div>
                                <strong>Automatic optimization</strong>
                                <p>
                                    Images are resized and converted to WebP
                                    automatically. Maximum upload: 10 MB.
                                </p>
                            </div>
                        </div>

                    </div>

                </section>

                <section class="vc-panel">

                    <div class="vc-section-heading">
                        <h2>Visibility</h2>
                        <p>Manage catalogue availability.</p>
                    </div>

                    <div class="vc-form-body">

                        <div class="vc-field">

                            <label for="vc-status">Status</label>

                            <select id="vc-status"
                                    name="is_active"
                                    required>

                                <option value="1"
                                    @selected((string) old('is_active', (int) $record->is_active) === '1')>
                                    Active
                                </option>

                                <option value="0"
                                    @selected((string) old('is_active', (int) $record->is_active) === '0')>
                                    Inactive
                                </option>

                            </select>

                            <small>
                                @if($isCollection)
                                    Controls collection visibility.
                                @else
                                    Inactive categories prevent new purchases
                                    of their associated products.
                                @endif
                            </small>

                        </div>

                        @if($isCollection)

                            <label class="vc-checkbox-field">

                                <input type="hidden"
                                       name="is_featured"
                                       value="0">

                                <input type="checkbox"
                                       name="is_featured"
                                       value="1"
                                       @checked(old('is_featured', $record->is_featured))>

                                <div>
                                    <strong>Featured collection</strong>
                                    <small>
                                        Mark for prominent storefront placement.
                                    </small>
                                </div>

                            </label>

                            <div class="vc-field">
                                <label for="vc-sort-order">
                                    Display order
                                </label>

                                <input type="number"
                                       id="vc-sort-order"
                                       name="sort_order"
                                       min="0"
                                       max="100000"
                                       value="{{ old('sort_order', $record->sort_order ?? 0) }}"
                                       required>

                                <small>
                                    Lower numbers appear first.
                                </small>
                            </div>

                        @endif

                    </div>

                </section>

            </aside>

        </div>

        <div class="vc-form-actions">

            <a href="{{ route($routePrefix . '.index') }}"
               class="vc-button vc-button-secondary">
                Cancel
            </a>

            <button type="submit"
                    class="vc-button vc-button-primary"
                    id="vc-submit-button">

                <i data-lucide="check"></i>

                <span>
                    {{ $editing ? 'Save changes' : 'Create ' . strtolower($singular) }}
                </span>

            </button>

        </div>

    </form>

</div>

@endsection

@push('scripts')
    <script src="{{ asset('js/admin-catalogue.js') }}"></script>
@endpush