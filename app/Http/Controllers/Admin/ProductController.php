<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Category;
use App\Models\Collection;
use App\Models\User;
use App\Services\ProductImageService;
use App\Services\AdminAuditService;
use App\Services\InventoryService;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

class ProductController extends Controller
{
    public function __construct(
        private ProductImageService $images,
        private AdminAuditService $audit,
        private InventoryService $inventory
    ) {}

    /*
    |--------------------------------------------------------------------------
    | Product Catalogue
    |--------------------------------------------------------------------------
    */

    public function index(Request $request)
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'category' => ['nullable', 'integer', 'exists:categories,id'],
            'status' => ['nullable', Rule::in(['active', 'inactive'])],
        ]);

        $query = Product::query()
            ->with([
                'category',
                'collectionRecord',
                'primaryImage',
            ])
            ->withCount('variants')
            ->withSum([
                'variants as physical_stock' => fn($q) =>
                $q->where('is_active', true)
            ], 'stock')
            ->withSum([
                'variants as reserved_quantity' => fn($q) =>
                $q->where('is_active', true)
            ], 'reserved_stock');

        if (!empty($filters['search'])) {

            $search = $filters['search'];

            $query->where(function ($q) use ($search) {

                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('sku', 'like', "%{$search}%")
                    ->orWhereHas('variants', function ($variant) use ($search) {

                        $variant->where('sku', 'like', "%{$search}%");
                    });
            });
        }

        if (!empty($filters['category'])) {

            $query->where(
                'category_id',
                $filters['category']
            );
        }

        if (!empty($filters['status'])) {

            $query->where(
                'is_active',
                $filters['status'] === 'active'
            );
        }

        $products = $query
            ->latest('id')
            ->paginate(15)
            ->withQueryString();

        $categories = Category::orderBy('name')->get();

        $statistics = [
            'total' => Product::count(),

            'active' => Product::where(
                'is_active',
                true
            )->count(),

            'inactive' => Product::where(
                'is_active',
                false
            )->count(),

            'variants' => ProductVariant::whereHas(
                'product'
            )->count(),
        ];

        return view('admin.products.index', compact(
            'products',
            'categories',
            'statistics',
            'filters'
        ));
    }

    /*
    |--------------------------------------------------------------------------
    | Create Product
    |--------------------------------------------------------------------------
    */

    public function create()
    {
        $product = new Product([
            'is_active' => false,
            'is_featured' => false,
            'is_new_arrival' => true,
        ]);

        $product->setRelation('variants', collect());
        $product->setRelation('images', collect());

        return $this->form($product, 'create');
    }

    public function store(Request $request)
    {
        return $this->save($request, null);
    }

    /*
    |--------------------------------------------------------------------------
    | Edit Product
    |--------------------------------------------------------------------------
    */

    public function edit(Product $product)
    {
        $product->load(['variants', 'images']);

        return $this->form($product, 'edit');
    }

    public function update(
        Request $request,
        Product $product
    ) {
        return $this->save($request, $product);
    }

    private function form(
        Product $product,
        string $view
    ) {
        $categories = Category::orderBy('name')->get();

        $collections = Collection::orderBy('sort_order')
            ->orderBy('name')
            ->get();

        return view(
            'admin.products.' . $view,
            compact(
                'product',
                'categories',
                'collections'
            )
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Validate Product Information
    |--------------------------------------------------------------------------
    */

    private function validateProduct(
        Request $request,
        ?Product $product
    ): array {

        $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'slug' => ['nullable', 'string', 'max:255'],
            'sku' => ['required', 'string', 'max:150'],
        ]);

        $request->merge([
            'name' => trim($request->name),

            'slug' => Str::slug(
                $request->input('slug')
                    ?: $request->name
            ),

            'sku' => Str::upper(
                trim($request->sku)
            ),
        ]);

        return $request->validate([

            'name' => [
                'required',
                'string',
                'max:255'
            ],

            'slug' => [
                'required',
                'string',
                'max:255',
                Rule::unique('products', 'slug')
                    ->ignore($product?->id),
            ],

            'sku' => [
                'required',
                'string',
                'max:150',
                Rule::unique('products', 'sku')
                    ->ignore($product?->id),
            ],

            'category_id' => [
                'required',
                'integer',
                'exists:categories,id',
            ],

            'collection_id' => [
                'nullable',
                'integer',
                'exists:collections,id',
            ],

            'price' => [
                'required',
                'numeric',
                'decimal:0,2',
                'min:0.01',
                'max:9999999999.99',
            ],

            'sale_price' => [
                'nullable',
                'numeric',
                'decimal:0,2',
                'min:0.01',
                'lt:price',
            ],

            'description' => [
                'nullable',
                'string',
                'max:30000'
            ],

            'short_description' => [
                'nullable',
                'string',
                'max:1000'
            ],

            'material' => [
                'nullable',
                'string',
                'max:255'
            ],

            'care_instructions' => [
                'nullable',
                'string',
                'max:5000'
            ],

            'is_active' => ['required', 'boolean'],

            'is_featured' => ['required', 'boolean'],

            'is_new_arrival' => ['required', 'boolean'],

            'meta_title' => [
                'nullable',
                'string',
                'max:255'
            ],

            'meta_description' => [
                'nullable',
                'string',
                'max:500'
            ],

            /*
             * Product variants
             */

            'variants' => [
                'required',
                'array',
                'min:1',
                'max:100'
            ],

            'variants.*' => [
                'required',
                'array:id,size,color,color_hex,sku,price,initial_stock,low_stock_threshold,is_active'
            ],

            'variants.*.id' => [
                'nullable',
                'integer',
                'distinct'
            ],

            'variants.*.size' => [
                'required',
                'string',
                'max:30'
            ],

           'variants.*.color' => [
    'required',
    'string',
    'max:50',
    'not_regex:/^__general__$/i',
],

            'variants.*.color_hex' => [
                'nullable',
                'regex:/^#[0-9A-Fa-f]{6}$/',
            ],

            'variants.*.sku' => [
                'required',
                'string',
                'max:150'
            ],

            'variants.*.price' => [
                'nullable',
                'numeric',
                'decimal:0,2',
                'min:0.01',
                'max:9999999999.99',
            ],


           'variants.*.initial_stock' => [
    'required_without:variants.*.id',
    'missing_with:variants.*.id',
    'integer',
    'min:0',
    'max:1000000',
],

            'variants.*.low_stock_threshold' => [
                'required',
                'integer',
                'min:0',
                'max:1000000',
            ],

            'variants.*.is_active' => [
                'required',
                'boolean'
            ],

            /*
             * Product images
             */

            'new_images' => [
                'nullable',
                'array',
                'max:10'
            ],

            'new_images.*' => [
                'required',
                'file',
                'mimes:jpg,jpeg,png,webp',
                'max:10240',
            ],

            'image_colors' => [
                'nullable',
                'array',
                'max:10'
            ],

            'image_colors.*' => [
                'nullable',
                'string',
                'max:50'
            ],

            'existing_images' => [
                'nullable',
                'array',
                'max:30'
            ],

            'existing_images.*.color' => [
                'nullable',
                'string',
                'max:50'
            ],

            'existing_images.*.alt_text' => [
                'nullable',
                'string',
                'max:255'
            ],

            'remove_images' => [
                'nullable',
                'array',
                'max:30'
            ],

            'remove_images.*' => [
                'integer',
                'distinct'
            ],

            'primary_image' => [
                'nullable',
                'string',
                'regex:/^(existing|new):[0-9]+$/',
            ],

        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | Save Product
    |--------------------------------------------------------------------------
    */

    private function save(
        Request $request,
        ?Product $product
    ) {
        $data = $this->validateProduct(
            $request,
            $product
        );

        $generated = [];

        $actorId = $request->user()->id;

        try {

            /*
             * Optimize images before acquiring database locks.
             */

            foreach (
                $request->file('new_images', [])
                as $index => $file
            ) {

                $generated[$index] = $this->images->process(
                    $file,
                    'products'
                );
            }

            $savedProduct = DB::transaction(
                function () use (
                    $request,
                    $data,
                    $product,
                    $generated,
                    $actorId
                ) {

                    $actor = User::query()
                        ->lockForUpdate()
                        ->findOrFail($actorId);

                    abort_unless(
                        $actor->hasAdminPermission(
                            'products.manage'
                        ),
                        403
                    );

                    abort_unless(
                        (int) $actor->security_version ===
                            (int) $request->session()->get(
                                'security_version',
                                -1
                            ),
                        403
                    );

                    $record = $product

                        ? Product::query()
                        ->lockForUpdate()
                        ->findOrFail($product->id)

                        : new Product();

                    $before = $record->exists
                        ? $record->getAttributes()
                        : [];

                    $category = Category::query()
                        ->findOrFail($data['category_id']);

                    $collection = !empty($data['collection_id'])

                        ? Collection::findOrFail(
                            $data['collection_id']
                        )

                        : null;

                    if (
                        $data['is_active']
                        && !$category->is_active
                    ) {

                        throw ValidationException::withMessages([
                            'category_id' =>
                            'An active product requires an active category.',
                        ]);
                    }

                    $record->fill([
                        'name' => $data['name'],
                        'slug' => $data['slug'],
                        'sku' => $data['sku'],
                        'category_id' => $category->id,
                        'collection_id' => $collection?->id,

                        // Maintain compatibility with existing storefront.
                        'collection' => $collection?->name,

                        'price' => $data['price'],
                        'sale_price' => $data['sale_price'] ?? null,

                        'description' =>
                        $data['description'] ?? null,

                        'short_description' =>
                        $data['short_description'] ?? null,

                        'material' =>
                        $data['material'] ?? null,

                        'care_instructions' =>
                        $data['care_instructions'] ?? null,

                        'is_active' => $data['is_active'],

                        'is_featured' =>
                        $data['is_featured'],

                        'is_new_arrival' =>
                        $data['is_new_arrival'],

                        'meta_title' =>
                        $data['meta_title'] ?? null,

                        'meta_description' =>
                        $data['meta_description'] ?? null,
                    ]);

                    $record->saveOrFail();

                    $this->saveVariants(
                        $record,
                        $data['variants']
                    );

                    $this->saveImages(
                        $record,
                        $data,
                        $generated
                    );

                    if (
                        $record->is_active
                        && !$record->variants()
                            ->where('is_active', true)
                            ->exists()
                    ) {

                        throw ValidationException::withMessages([
                            'variants' =>
                            'A published product needs at least one active variant.',
                        ]);
                    }

                    if (
                        $record->is_active
                        && !$record->images()->exists()
                    ) {

                        throw ValidationException::withMessages([
                            'new_images' =>
                            'A published product requires at least one image.',
                        ]);
                    }

                    $this->audit->record(
                        $actor,

                        $product
                            ? 'product.updated'
                            : 'product.created',

                        ($product
                            ? 'Updated product: '
                            : 'Created product: '
                        ) . $record->name,

                        [
                            'product_id' => $record->id,
                            'before' => $before,
                            'after' => $record->getAttributes(),
                            'variant_count' =>
                            $record->variants()->count(),
                            'image_count' =>
                            $record->images()->count(),
                        ]
                    );

                    return $record;
                },
                3
            );
        } catch (Throwable $exception) {

            /*
             * Delete only newly generated files if saving fails.
             */

            foreach ($generated as $image) {

                $this->images->deleteGeneratedFiles([
                    $image['image_path'],
                    $image['thumbnail_path'],
                    $image['medium_path'],
                ]);
            }

            throw $exception;
        }

        return redirect()
            ->route(
                'admin.products.edit',
                $savedProduct
            )
            ->with(
                'success',
                $product
                    ? 'Product updated successfully.'
                    : 'Product created successfully with opening inventory balances.'
            );
    }

    /*
    |--------------------------------------------------------------------------
    | Save Product Variants
    |--------------------------------------------------------------------------
    */

    private function saveVariants(
        Product $product,
        array $rows
    ): void {

        $existing = $product->variants()
            ->orderBy('id')
            ->lockForUpdate()
            ->get()
            ->keyBy('id');

        $submittedIds = collect($rows)
            ->pluck('id')
            ->filter()
            ->map(fn($id) => (int) $id)
            ->all();

        /*
         * Existing variants cannot be silently removed.
         */

        if ($existing->keys()->diff($submittedIds)->isNotEmpty()) {

            throw ValidationException::withMessages([
                'variants' =>
                'Existing variants must be retained. Deactivate unwanted variants instead.',
            ]);
        }

        $combinations = [];

        $skus = [];

        foreach ($rows as $index => $row) {

            $size = Str::upper(trim($row['size']));

            $color = trim($row['color']);

            $sku = Str::upper(trim($row['sku']));

            $combination = Str::lower(
                $size . '|' . $color
            );

            if (
                $size === ''
                || $color === ''
                || $sku === ''
            ) {

                throw ValidationException::withMessages([
                    "variants.{$index}.sku" =>
                    'Size, colour and SKU cannot be empty.',
                ]);
            }

            if (isset($combinations[$combination])) {

                throw ValidationException::withMessages([
                    "variants.{$index}.size" =>
                    'This colour and size combination already exists.',
                ]);
            }

            if (isset($skus[$sku])) {

                throw ValidationException::withMessages([
                    "variants.{$index}.sku" =>
                    'Duplicate variant SKU.',
                ]);
            }

            $combinations[$combination] = true;

            $skus[$sku] = true;

            $variant = !empty($row['id'])

                ? $existing->get((int) $row['id'])

                : new ProductVariant();

            if (!$variant) {

                throw ValidationException::withMessages([
                    'variants' =>
                    'An invalid product variant was submitted.',
                ]);
            }

            /*
             * Preserve existing variant identity.
             */

            if (
                $variant->exists
                && (
                    $variant->size !== $size
                    || $variant->color !== $color
                    || $variant->sku !== $sku
                )
            ) {

                throw ValidationException::withMessages([
                    "variants.{$index}.sku" =>
                    'Existing variant identity cannot be changed. Deactivate it and create a replacement.',
                ]);
            }

            $skuExists = ProductVariant::query()
                ->where('sku', $sku)
                ->when(
                    $variant->exists,
                    fn($q) => $q->where(
                        'id',
                        '!=',
                        $variant->id
                    )
                )
                ->exists();

            if ($skuExists) {

                throw ValidationException::withMessages([
                    "variants.{$index}.sku" =>
                    'This variant SKU is already in use.',
                ]);
            }

            $isNew = !$variant->exists;

            $variant->fill([
                'product_id' => $product->id,
                'size' => $size,
                'color' => $color,
                'color_hex' => $row['color_hex'] ?? null,
                'sku' => $sku,
                'price' => $row['price'] ?? null,

                'low_stock_threshold' =>
                $row['low_stock_threshold'],

                'is_active' => $row['is_active'],
            ]);
if ($isNew) {

    $variant->stock = (int) $row['initial_stock'];

    $variant->reserved_stock = 0;

}

            $variant->saveOrFail();

            if ($isNew) {

                $this->inventory->recordOpeningBalance(
                    $variant
                );
            }
        }
    }



    private function resolveImageColor(
    ?string $color,
    array $validColors,
    string $field
): ?string {

    $color = trim($color ?? '');

    // Explicitly selected general photograph.

    if ($color === '__general__') {

        return null;

    }

    // Prevent accidental missing colour assignments.

    if ($color === '') {

        throw ValidationException::withMessages([
            $field =>
                'Please assign a colour to every product image.',
        ]);

    }

    // Match colours without case sensitivity.

    $normalized = Str::lower($color);

    if (!array_key_exists($normalized, $validColors)) {

        throw ValidationException::withMessages([
            $field =>
                'The selected image colour does not exist among the product variants.',
        ]);

    }

    // Return the actual stored variant colour.

    return $validColors[$normalized];

}

    /*
    |--------------------------------------------------------------------------
    | Save Product Images
    |--------------------------------------------------------------------------
    */

   private function saveImages(
    Product $product,
    array $data,
    array $generated
): void {

    /*
    |--------------------------------------------------------------------------
    | Retrieve Valid Product Colours
    |--------------------------------------------------------------------------
    */

    $validColors = [];

    $variantColors = $product->variants()
        ->orderBy('id')
        ->pluck('color');

    foreach ($variantColors as $color) {

        $color = trim($color);

        $normalized = Str::lower($color);

        if ($normalized !== '') {

            $validColors[$normalized] ??= $color;

        }

    }

    /*
    |--------------------------------------------------------------------------
    | Lock Existing Product Images
    |--------------------------------------------------------------------------
    */

    $existing = $product->images()
        ->lockForUpdate()
        ->get()
        ->keyBy('id');

    $removeIds = collect(
        $data['remove_images'] ?? []
    )->map(fn($id) => (int) $id);

    /*
    |--------------------------------------------------------------------------
    | Remove Selected Images
    |--------------------------------------------------------------------------
    */

    foreach ($removeIds as $id) {

        if (!$existing->has($id)) {

            throw ValidationException::withMessages([
                'remove_images' =>
                    'Invalid product image.',
            ]);

        }

        // Retain physical files for historical order snapshots.

        $existing->get($id)->delete();

        $existing->forget($id);

    }

    /*
    |--------------------------------------------------------------------------
    | Maximum Product Images
    |--------------------------------------------------------------------------
    */

    if ($existing->count() + count($generated) > 30) {

        throw ValidationException::withMessages([
            'new_images' =>
                'A product can have a maximum of 30 images.',
        ]);

    }

    /*
    |--------------------------------------------------------------------------
    | Update Existing Product Images
    |--------------------------------------------------------------------------
    */

    foreach (
        $data['existing_images'] ?? []
        as $id => $details
    ) {

        if ($removeIds->contains((int) $id)) {

            continue;

        }

        $image = $existing->get((int) $id);

        if (!$image) {

            throw ValidationException::withMessages([
                'existing_images' =>
                    'Invalid image information.',
            ]);

        }

        $resolvedColor = $this->resolveImageColor(
            $details['color'] ?? null,
            $validColors,
            "existing_images.{$id}.color"
        );

        $image->update([

            'color' => $resolvedColor,

            'alt_text' => $details['alt_text'] ?? null,

        ]);

    }

    /*
    |--------------------------------------------------------------------------
    | Save Newly Uploaded Images
    |--------------------------------------------------------------------------
    */

    $newIds = [];

    $sortOrder = (int) $product->images()
        ->max('sort_order');

    foreach ($generated as $index => $image) {

        $resolvedColor = $this->resolveImageColor(
            $data['image_colors'][$index] ?? null,
            $validColors,
            "image_colors.{$index}"
        );

        $sortOrder++;

        $created = $product->images()->create(

            array_merge($image, [

                'alt_text' => $product->name,

                'color' => $resolvedColor,

                'is_primary' => false,

                'sort_order' => $sortOrder,

            ])

        );

        $newIds[$index] = $created->id;

    }

    /*
    |--------------------------------------------------------------------------
    | Resolve Primary Product Image
    |--------------------------------------------------------------------------
    */

    $primary = $data['primary_image'] ?? null;

    $primaryId = null;

    if ($primary) {

        [$type, $id] = explode(':', $primary, 2);

        $primaryId = $type === 'new'

            ? ($newIds[(int) $id] ?? null)

            : ($existing->has((int) $id)
                ? (int) $id
                : null);

    }

    /*
    |--------------------------------------------------------------------------
    | Primary Image Fallback
    |--------------------------------------------------------------------------
    */

    if (!$primaryId) {

        $primaryId = $product->images()
            ->where('is_primary', true)
            ->value('id');

    }

    if (!$primaryId) {

        $primaryId = $product->images()
            ->first()?->id;

    }

    /*
    |--------------------------------------------------------------------------
    | Apply Primary Image
    |--------------------------------------------------------------------------
    */

    $product->images()->update([

        'is_primary' => false,

    ]);

    if ($primaryId) {

        $product->images()
            ->where('id', $primaryId)
            ->update([

                'is_primary' => true,

            ]);

    }

}

    /*
    |--------------------------------------------------------------------------
    | Publish or Archive Product
    |--------------------------------------------------------------------------
    */

    public function status(
        Request $request,
        Product $product
    ) {

        $data = $request->validate([
            'is_active' => ['required', 'boolean'],
        ]);

        DB::transaction(function () use (
            $request,
            $product,
            $data
        ) {

            $actor = User::query()
                ->lockForUpdate()
                ->findOrFail($request->user()->id);

            abort_unless(
                $actor->hasAdminPermission('products.manage'),
                403
            );

            abort_unless(
                (int) $actor->security_version ===
                    (int) $request->session()->get(
                        'security_version',
                        -1
                    ),
                403
            );

            $record = Product::query()
                ->lockForUpdate()
                ->findOrFail($product->id);

            if ($data['is_active']) {

                if (
                    !$record->category?->is_active
                    || !$record->variants()
                        ->where('is_active', true)
                        ->exists()
                    || !$record->images()->exists()
                ) {

                    throw ValidationException::withMessages([
                        'is_active' =>
                        'Publishing requires an active category, active variant and product image.',
                    ]);
                }
            }

            $previous = $record->is_active;

            $record->update([
                'is_active' => $data['is_active'],
            ]);

            $this->audit->record(
                $actor,

                $record->is_active
                    ? 'product.published'
                    : 'product.archived',

                ($record->is_active
                    ? 'Published product: '
                    : 'Archived product: '
                ) . $record->name,

                [
                    'product_id' => $record->id,
                    'previous_status' => $previous,
                    'current_status' => $record->is_active,
                ]
            );
        }, 3);

        return back()->with(
            'success',
            $data['is_active']
                ? 'Product published successfully.'
                : 'Product archived successfully.'
        );
    }
}
