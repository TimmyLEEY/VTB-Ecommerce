@php
    $editing = $product->exists;

    $variantRows = old(
        'variants',
        $product->variants
            ->map(function ($variant) {
                return [
                    'id' => $variant->id,
                    'size' => $variant->size,
                    'color' => $variant->color,
                    'color_hex' => $variant->color_hex,
                    'sku' => $variant->sku,
                    'price' => $variant->price,
                    'low_stock_threshold' => $variant->low_stock_threshold,
                    'is_active' => $variant->is_active,
                    'stock' => $variant->stock,
                    'reserved_stock' => $variant->reserved_stock,
                ];
            })
            ->values()
            ->all(),
    );
@endphp

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/admin-products.css') }}">
@endpush

@push('scripts')
    <script src="{{ asset('js/admin-products.js') }}"></script>
@endpush

<div class="vp-page">

    <a href="{{ route('admin.products.index') }}" class="vp-back">

        <i data-lucide="arrow-left"></i>
        Back to catalogue

    </a>

    <div class="va-page-heading">

        <div>

            <span class="va-eyebrow">
                COMMERCE / PRODUCT EDITOR
            </span>

            <h1>
                {{ $editing ? 'Edit product.' : 'Create product.' }}
            </h1>

            <p>
                {{ $editing ? $product->name : 'Introduce something new to the VTB catalogue.' }}
            </p>

        </div>

        <button type="submit" form="vp-product-form" class="va-button">

            <i data-lucide="save"></i>

            Save product

        </button>

    </div>

    @if ($errors->any())

        <div class="vp-errors">

            <strong>Please correct the following:</strong>

            <ul>

                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach

            </ul>

        </div>

    @endif

    <form id="vp-product-form" method="POST" enctype="multipart/form-data"
        action="{{ $editing ? route('admin.products.update', $product) : route('admin.products.store') }}"
        data-loader-message="Saving product and optimizing images...">

        @csrf

        @if ($editing)
            @method('PUT')
        @endif

        <div class="vp-editor-grid">

            <div class="vp-editor-main">

                {{-- PRODUCT INFORMATION --}}

                <section class="va-panel vp-section">

                    <div class="va-panel-heading">

                        <div>
                            <h2>Product information</h2>
                            <p>Define your product identity.</p>
                        </div>

                        <i data-lucide="shirt"></i>

                    </div>

                    <div class="vp-field">

                        <label for="vp-name">Product name *</label>

                        <input id="vp-name" name="name" required maxlength="255"
                            value="{{ old('name', $product->name) }}" placeholder="e.g. VTB Signature Oversized Tee">

                    </div>

                    <div class="vp-two-columns">

                        <div class="vp-field">

                            <label for="vp-slug">URL slug *</label>

                            <input id="vp-slug" name="slug" required maxlength="255"
                                value="{{ old('slug', $product->slug) }}" placeholder="vtb-signature-tee">

                        </div>

                        <div class="vp-field">

                            <label for="vp-sku">Product SKU *</label>

                            <input id="vp-sku" name="sku" required maxlength="150"
                                value="{{ old('sku', $product->sku) }}" placeholder="VTB-TEE-001">

                        </div>

                    </div>

                    <div class="vp-field">

                        <label>Short description</label>

                        <textarea name="short_description" rows="3" maxlength="1000" placeholder="A short introduction to this product.">{{ old('short_description', $product->short_description) }}</textarea>

                    </div>

                    <div class="vp-field">

                        <label>Full description</label>

                        <textarea name="description" rows="7" maxlength="30000" placeholder="Describe the fit, inspiration and details.">{{ old('description', $product->description) }}</textarea>

                    </div>

                </section>

                {{-- PRICING --}}

                <section class="va-panel vp-section">

                    <div class="va-panel-heading">

                        <div>
                            <h2>Pricing</h2>
                            <p>All prices are in Nigerian Naira.</p>
                        </div>

                        <i data-lucide="wallet"></i>

                    </div>

                    <div class="vp-two-columns">

                        <div class="vp-field">

                            <label>Regular price (₦) *</label>

                            <input type="number" name="price" min="0.01" max="9999999999.99" step="0.01"
                                required value="{{ old('price', $product->price) }}">

                        </div>

                        <div class="vp-field">

                            <label>Sale price (₦)</label>

                            <input type="number" name="sale_price" min="0.01" step="0.01"
                                value="{{ old('sale_price', $product->sale_price) }}">

                            <small>
                                Leave empty if there is no discount.
                            </small>

                        </div>

                    </div>

                </section>

                {{-- PRODUCT MEDIA --}}

                <section class="va-panel vp-section">

                    <div class="va-panel-heading">

                        <div>
                            <h2>Product media</h2>
                            <p>
                                Upload front, back and detail photographs.
                                Assign each photograph to its corresponding product colour.
                            </p>
                        </div>

                        <i data-lucide="images"></i>

                    </div>

                    <div class="vp-media-grid" id="vp-existing-images">

                        @foreach ($product->images as $image)
                            <div class="vp-media-card">

                                <img src="{{ $image->thumbnail_url }}" alt="{{ $image->alt_text ?? $product->name }}"
                                    loading="lazy">

                                <div class="vp-media-details">

                                    <label class="vp-radio">

                                        <input type="radio" name="primary_image" value="existing:{{ $image->id }}"
                                            @checked(old('primary_image', $image->is_primary ? 'existing:' . $image->id : null) === 'existing:' . $image->id)>

                                        Primary image

                                    </label>

                                    @php
                                        $assignedColor = old('existing_images.' . $image->id . '.color', $image->color);

                                        $assignedColor = filled($assignedColor) ? $assignedColor : '__general__';
                                    @endphp

                                    <div class="vp-field">

                                        <label for="vp-image-color-{{ $image->id }}">
                                            Assigned colour *
                                        </label>

                                        <select id="vp-image-color-{{ $image->id }}"
                                            name="existing_images[{{ $image->id }}][color]"
                                            class="vp-image-color-select" data-image-color="true"
                                            data-initial-color="{{ $assignedColor }}" required>

                                            <option value="{{ $assignedColor }}" selected>
                                                {{ $assignedColor === '__general__' ? 'General image — All colours' : $assignedColor }}
                                            </option>

                                        </select>

                                    </div>

                                    <input type="text" name="existing_images[{{ $image->id }}][alt_text]"
                                        maxlength="255" placeholder="Image description"
                                        value="{{ old('existing_images.' . $image->id . '.alt_text', $image->alt_text) }}">

                                    <label class="vp-remove-label">

                                        <input type="checkbox" name="remove_images[]" value="{{ $image->id }}"
                                            @checked(in_array($image->id, old('remove_images', [])))>

                                        Remove image

                                    </label>

                                </div>

                            </div>
                        @endforeach

                    </div>

                    <label class="vp-upload" for="vp-image-input">

                        <i data-lucide="image-plus"></i>

                        <strong>Upload product images</strong>

                        <span>
                            JPG, PNG or WebP · Maximum 10 MB each
                        </span>

                        <small>
                            Select up to 10 images per upload.
                        </small>

                    </label>

                    <input type="file" id="vp-image-input" name="new_images[]"
                        accept="image/jpeg,image/png,image/webp" multiple hidden>

                    <div id="vp-new-images" class="vp-media-grid"></div>

                    <div class="vp-notice">

                        <i data-lucide="zap"></i>

                        <p>
                            Images are automatically converted to WebP
                            and optimized for mobile, catalogue and
                            full-size product displays.
                        </p>

                    </div>


                    <div class="vp-notice">

    <i data-lucide="palette"></i>

    <p>
        Generate your product variants to populate
        the image colour dropdowns automatically.

        Assign front, back and detail photographs
        to their corresponding colours.

        Select General image only for photographs
        that genuinely apply to all product colours.
    </p>

</div>

                </section>

                {{-- VARIANT GENERATOR --}}

                <section class="va-panel vp-section">

                    <div class="va-panel-heading">

                        <div>
                            <h2>Product variants</h2>
                            <p>Generate sizes and colour combinations.</p>
                        </div>

                        <i data-lucide="layers"></i>

                    </div>

                    <div class="vp-generator">

                        <div class="vp-two-columns">

                            <div class="vp-field">

                                <label>Sizes</label>

                                <input type="text" id="vp-generate-sizes" placeholder="S, M, L, XL, XXL">

                                <small>
                                    Separate each size with a comma.
                                </small>

                            </div>

                            <div class="vp-field">

                                <label>Colours</label>

                                <input type="text" id="vp-generate-colors" placeholder="Black, White, Cream">

                                <small>
                                    Separate each colour with a comma.
                                </small>

                            </div>

                        </div>

                        <button type="button" id="vp-generate-button" class="va-button">

                            <i data-lucide="wand-sparkles"></i>
                            Generate variants

                        </button>

                    </div>

                    <div class="vp-variant-heading">

                        <strong>
                            Variant configuration
                        </strong>

                        <button type="button" id="vp-add-variant" class="va-button va-button-outline">

                            <i data-lucide="plus"></i>
                            Add variant

                        </button>

                    </div>

                    <div id="vp-variant-list"></div>

                    <div class="vp-notice">

                        <i data-lucide="boxes"></i>

                     <p>
    Set the initial stock quantity for each new variant.
    Opening inventory balances are recorded automatically
    when the product is saved.

    Subsequent stock adjustments, restocking and
    reservations are managed through Inventory.

    Existing variants can be deactivated but not deleted.
</p>
                    </div>

                </section>

                {{-- PRODUCT DETAILS --}}

                <section class="va-panel vp-section">

                    <div class="va-panel-heading">

                        <div>
                            <h2>Material & care</h2>
                            <p>Help customers understand the garment.</p>
                        </div>

                    </div>

                    <div class="vp-field">

                        <label>Material</label>

                        <input name="material" maxlength="255" value="{{ old('material', $product->material) }}"
                            placeholder="e.g. 100% heavyweight cotton">

                    </div>

                    <div class="vp-field">

                        <label>Care instructions</label>

                        <textarea name="care_instructions" rows="4" maxlength="5000" placeholder="Machine wash cold...">{{ old('care_instructions', $product->care_instructions) }}</textarea>

                    </div>

                </section>

                {{-- SEO --}}

                <section class="va-panel vp-section">

                    <div class="va-panel-heading">

                        <div>
                            <h2>Search engine optimization</h2>
                            <p>Control how this product is presented to search engines.</p>
                        </div>

                        <i data-lucide="globe"></i>

                    </div>

                    <div class="vp-field">

                        <label>Meta title</label>

                        <input name="meta_title" maxlength="255"
                            value="{{ old('meta_title', $product->meta_title) }}">

                        <small>
                            Recommended length: 50–60 characters.
                        </small>

                    </div>

                    <div class="vp-field">

                        <label>Meta description</label>

                        <textarea name="meta_description" maxlength="500" rows="4">{{ old('meta_description', $product->meta_description) }}</textarea>

                        <small>
                            Recommended length: 150–160 characters.
                        </small>

                    </div>

                </section>

            </div>

            {{-- RIGHT SIDEBAR --}}

            <aside class="vp-editor-aside">

                <section class="va-panel vp-section">

                    <div class="va-panel-heading">

                        <div>
                            <h2>Publication</h2>
                            <p>Control product visibility.</p>
                        </div>

                    </div>

                    <div class="vp-field">

                        <label>Product status</label>

                        <select name="is_active">

                            <option value="0" @selected(!old('is_active', $product->is_active))>
                                Unpublished
                            </option>

                            <option value="1" @selected(old('is_active', $product->is_active))>
                                Published
                            </option>

                        </select>

                    </div>

                    <label class="vp-switch-row">

                        <div>
                            <strong>Featured product</strong>
                            <small>Highlight in selected storefront sections.</small>
                        </div>

                        <input type="hidden" name="is_featured" value="0">

                        <input type="checkbox" name="is_featured" value="1" @checked(old('is_featured', $product->is_featured))>

                    </label>

                    <label class="vp-switch-row">

                        <div>
                            <strong>New arrival</strong>
                            <small>Include in the new arrivals selection.</small>
                        </div>

                        <input type="hidden" name="is_new_arrival" value="0">

                        <input type="checkbox" name="is_new_arrival" value="1" @checked(old('is_new_arrival', $product->is_new_arrival))>

                    </label>

                </section>

                <section class="va-panel vp-section">

                    <div class="va-panel-heading">

                        <div>
                            <h2>Organization</h2>
                            <p>Organize your catalogue.</p>
                        </div>

                    </div>

                    <div class="vp-field">

                        <label>Category *</label>

                        <select name="category_id" required>

                            <option value="">
                                Select category
                            </option>

                            @foreach ($categories as $category)
                                <option value="{{ $category->id }}" @selected(old('category_id', $product->category_id) == $category->id)>

                                    {{ $category->name }}

                                    {{ !$category->is_active ? '(Inactive)' : '' }}

                                </option>
                            @endforeach

                        </select>

                    </div>

                    <div class="vp-field">

                        <label>Collection</label>

                        <select name="collection_id">

                            <option value="">
                                No collection
                            </option>

                            @foreach ($collections as $collection)
                                <option value="{{ $collection->id }}" @selected(old('collection_id', $product->collection_id) == $collection->id)>

                                    {{ $collection->name }}

                                    {{ !$collection->is_active ? '(Inactive)' : '' }}

                                </option>
                            @endforeach

                        </select>

                    </div>

                </section>

                @if ($editing)

                    <section class="va-panel vp-section">

                        <div class="va-panel-heading">

                            <div>
                                <h2>Inventory summary</h2>
                                <p>Active product variants.</p>
                            </div>

                        </div>

                        <div class="vp-inventory-row">

                            <span>Physical stock</span>

                            <strong>
                                {{ $product->total_stock }}
                            </strong>

                        </div>

                        <div class="vp-inventory-row">

                            <span>Reserved stock</span>

                            <strong>
                                {{ $product->total_reserved_stock }}
                            </strong>

                        </div>

                        <div class="vp-inventory-row">

                            <span>Available stock</span>

                            <strong>
                                {{ $product->total_available_stock }}
                            </strong>

                        </div>

                        @if (Route::has('admin.inventory.index') && auth()->user()->hasAdminPermission('inventory.manage'))
                            <a href="{{ route('admin.inventory.index') }}" class="va-button vp-full-button">

                                Manage inventory

                            </a>
                        @endif

                    </section>

                @endif

                <section class="va-panel vp-section">

                    <button type="submit" class="va-button vp-full-button">

                        <i data-lucide="save"></i>

                        {{ $editing ? 'Save changes' : 'Create product' }}

                    </button>

                    <a href="{{ route('admin.products.index') }}" class="va-button va-button-outline vp-full-button">

                        Cancel

                    </a>

                </section>

            </aside>

        </div>

    </form>

</div>

<script type="application/json" id="vp-variant-data">
    {!! json_encode(
        array_values($variantRows),
        JSON_HEX_TAG |
        JSON_HEX_AMP |
        JSON_HEX_APOS |
        JSON_HEX_QUOT |
        JSON_INVALID_UTF8_SUBSTITUTE
    ) !!}
</script>
