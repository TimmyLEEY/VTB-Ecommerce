<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Enums\InventoryMovementType;
use App\Models\ProductVariant;
use App\Models\InventoryMovement;
use App\Models\Category;
use App\Models\User;
use App\Services\InventoryService;

use Illuminate\Http\Request;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class InventoryController extends Controller
{
    public function __construct(
        private InventoryService $inventory
    ) {}

    /*
    |--------------------------------------------------------------------------
    | Inventory Dashboard
    |--------------------------------------------------------------------------
    */

    public function index(Request $request)
    {
        $filters = $this->validateFilters($request);

        $query = $this->inventoryQuery($filters);

        $variants = $query
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString();

        $base = ProductVariant::query()
            ->whereHas('product');

        $active = (clone $base)
            ->inventoryActive();

        $statistics = [

            'total_variants' => (clone $base)->count(),

            'active_variants' => (clone $active)->count(),

            'physical_stock' => (int) (clone $base)
                ->sum('stock'),

            'reserved_stock' => (int) (clone $base)
                ->sum('reserved_stock'),

            'available_stock' => (int) (clone $base)
                ->selectRaw(
                    'COALESCE(SUM(stock - reserved_stock), 0) AS available'
                )
                ->value('available'),

            'low_stock' => (clone $active)
                ->whereRaw('stock - reserved_stock > 0')
                ->whereRaw(
                    'stock - reserved_stock <= low_stock_threshold'
                )
                ->count(),

            'out_of_stock' => (clone $active)
                ->whereColumn('stock', '<=', 'reserved_stock')
                ->count(),

            'fully_reserved' => (clone $active)
                ->where('stock', '>', 0)
                ->whereColumn('stock', '=', 'reserved_stock')
                ->count(),

            'inactive_variants' => (clone $base)
                ->inventoryInactive()
                ->count(),

        ];

        $categories = Category::query()
            ->orderBy('name')
            ->get();

        $colors = (clone $base)
            ->select('color')
            ->distinct()
            ->orderBy('color')
            ->pluck('color');

        $sizes = (clone $base)
            ->select('size')
            ->distinct()
            ->orderBy('size')
            ->pluck('size');

        $recentMovements = InventoryMovement::query()
            ->latest('created_at')
            ->latest('id')
            ->limit(8)
            ->get();

        return view('admin.inventory.index', compact(
            'variants',
            'statistics',
            'categories',
            'colors',
            'sizes',
            'filters',
            'recentMovements'
        ));
    }

    /*
    |--------------------------------------------------------------------------
    | Individual Variant Inventory
    |--------------------------------------------------------------------------
    */

    public function show(ProductVariant $variant)
    {
        $variant->load([
            'product.category',
            'product.images',
        ]);
        abort_unless($variant->product, 404);

        $movements = $variant->inventoryMovements()
            ->latest('created_at')
            ->latest('id')
            ->paginate(15)
            ->withQueryString();

        $adjustmentTypes = $this->adjustmentTypes();

        $operationId = (string) Str::uuid();

        return view('admin.inventory.show', compact(
            'variant',
            'movements',
            'adjustmentTypes',
            'operationId'
        ));
    }

    /*
    |--------------------------------------------------------------------------
    | Secure Inventory Adjustments
    |--------------------------------------------------------------------------
    */

    public function adjust(
        Request $request,
        ProductVariant $variant
    ) {

        $allowedTypes = array_map(
            fn(InventoryMovementType $type) => $type->value,
            $this->adjustmentTypes()
        );

        $request->merge([
            'reason' => is_string($request->input('reason'))
                ? trim($request->input('reason'))
                : $request->input('reason'),
        ]);

        $data = $request->validate([

            'type' => [
                'required',
                'string',
                Rule::in($allowedTypes),
            ],

            'quantity' => [
                'required',
                'integer',
                'min:1',
                'max:1000000',
            ],

            'reason' => [
                'required',
                'string',
                'max:1000',
            ],

            'operation_id' => [
                'required',
                'uuid',
            ],

        ]);

        $type = InventoryMovementType::from(
            $data['type']
        );

        $quantity = (int) $data['quantity'];

        $increase = in_array($type, [

            InventoryMovementType::Restock,

            InventoryMovementType::AdjustmentIncrease,

        ], true);

        $quantityChange = $increase
            ? $quantity
            : -$quantity;

        $actorId = $request->user()->id;

        DB::transaction(function () use (
            $request,
            $variant,
            $data,
            $type,
            $quantityChange,
            $actorId
        ) {

            /*
             * Recheck administrator permissions while
             * holding a database lock.
             */

            $actor = User::query()
                ->lockForUpdate()
                ->findOrFail($actorId);

            abort_unless(
                $actor->hasAdminPermission(
                    'inventory.manage'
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

            abort_unless(
                $variant->product()->exists(),
                404
            );

            /*
             * InventoryService handles:
             *
             * - Variant locking
             * - Reservation protection
             * - Duplicate operation prevention
             * - Opening inventory balances
             * - Stock movement recording
             */

            $this->inventory->adjustStock(

                variant: $variant,

                quantityChange: $quantityChange,

                type: $type,

                admin: $actor,

                reason: $data['reason'],

                operationId: $data['operation_id']

            );
        }, 3);

        return redirect()
            ->route(
                'admin.inventory.show',
                $variant
            )
            ->with(
                'success',
                'Inventory adjustment recorded successfully.'
            );
    }

    /*
    |--------------------------------------------------------------------------
    | Inventory Movement History
    |--------------------------------------------------------------------------
    */

    public function movements(Request $request)
    {
        $movementTypes = InventoryMovementType::cases();

        $filters = $request->validate([

            'search' => [
                'nullable',
                'string',
                'max:100',
            ],

            'type' => [
                'nullable',
                Rule::in(
                    array_map(
                        fn($type) => $type->value,
                        $movementTypes
                    )
                ),
            ],

            'date_from' => [
                'nullable',
                'date_format:Y-m-d',
            ],

            'date_to' => [
                'nullable',
                'date_format:Y-m-d',
                'after_or_equal:date_from',
            ],

        ]);

        $query = InventoryMovement::query();

        if (!empty($filters['search'])) {

            $search = trim($filters['search']);

            $query->where(function ($q) use ($search) {

                $q->where(
                    'product_name',
                    'like',
                    "%{$search}%"
                )
                    ->orWhere(
                        'variant_sku',
                        'like',
                        "%{$search}%"
                    )
                    ->orWhere(
                        'color',
                        'like',
                        "%{$search}%"
                    )
                    ->orWhere(
                        'actor_name',
                        'like',
                        "%{$search}%"
                    )
                    ->orWhere(
                        'reason',
                        'like',
                        "%{$search}%"
                    );
            });
        }

        if (!empty($filters['type'])) {

            $query->where(
                'type',
                $filters['type']
            );
        }

        if (!empty($filters['date_from'])) {

            $query->where(
                'created_at',
                '>=',
                $filters['date_from'] . ' 00:00:00'
            );
        }

        if (!empty($filters['date_to'])) {

            $endDate = \Carbon\Carbon::parse(
                $filters['date_to']
            )->addDay()->startOfDay();

            $query->where(
                'created_at',
                '<',
                $endDate
            );
        }

        $movements = $query
            ->latest('created_at')
            ->latest('id')
            ->paginate(30)
            ->withQueryString();

        return view('admin.inventory.movements', compact(
            'movements',
            'movementTypes',
            'filters'
        ));
    }

    /*
    |--------------------------------------------------------------------------
    | Export Inventory CSV
    |--------------------------------------------------------------------------
    */

    public function export(Request $request)
    {
        $filters = $this->validateFilters($request);

        $query = $this->inventoryQuery($filters)
    ->without('product.images');

        $filename = 'VTB-inventory-'
            . now()->format('Y-m-d-His')
            . '.csv';

        return response()->streamDownload(

            function () use ($query) {

                $output = fopen('php://output', 'w');

                try {

                    // UTF-8 BOM for Microsoft Excel.

                    fwrite($output, "\xEF\xBB\xBF");

                    fputcsv($output, [

                        'Product',

                        'SKU',

                        'Category',

                        'Colour',

                        'Size',

                        'Physical Stock',

                        'Reserved Stock',

                        'Available Stock',

                        'Low Stock Threshold',

                        'Status',

                    ], ',', '"', '');

                    foreach (
                        $query->lazyById(500)
                        as $variant
                    ) {

                        $status = match ($variant->inventory_status) {

                            'inactive' => 'Inactive',

                            'fully_reserved' => 'Fully reserved',

                            'out_of_stock' => 'Out of stock',

                            'low_stock' => 'Low stock',

                            default => 'In stock',
                        };

                        fputcsv($output, [

                            $this->safeCsv(
                                $variant->product?->name
                            ),

                            $this->safeCsv(
                                $variant->sku
                            ),

                            $this->safeCsv(
                                $variant->product?->category?->name
                            ),

                            $this->safeCsv(
                                $variant->color
                            ),

                            $this->safeCsv(
                                $variant->size
                            ),

                            $variant->stock,

                            $variant->reserved_stock,

                            $variant->available_stock,

                            $variant->low_stock_threshold,

                            $status,

                        ], ',', '"', '');
                    }
                } finally {

                    fclose($output);
                }
            },

            $filename,

            [

                'Content-Type' =>
                'text/csv; charset=UTF-8',

                'Cache-Control' =>
                'no-store, private',

                'X-Content-Type-Options' =>
                'nosniff',

            ]

        );
    }

    /*
    |--------------------------------------------------------------------------
    | Validate Inventory Filters
    |--------------------------------------------------------------------------
    */

    private function validateFilters(
        Request $request
    ): array {

        return $request->validate([

            'search' => [
                'nullable',
                'string',
                'max:100',
            ],

            'category' => [
                'nullable',
                'integer',
                'exists:categories,id',
            ],

            'color' => [
                'nullable',
                'string',
                'max:50',
            ],

            'size' => [
                'nullable',
                'string',
                'max:30',
            ],

            'status' => [
                'nullable',
                Rule::in([

                    'in_stock',

                    'low_stock',

                    'out_of_stock',

                    'fully_reserved',

                    'inactive',

                ]),
            ],

        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | Shared Inventory Query
    |--------------------------------------------------------------------------
    */

    private function inventoryQuery(
        array $filters
    ): Builder {

        $query = ProductVariant::query()
            ->whereHas('product')
            ->with([

                'product.category',

                'product.images',

            ]);

        /*
         * Product and variant search
         */

        if (!empty($filters['search'])) {

            $search = trim($filters['search']);

            $query->where(function ($q) use ($search) {

                $q->where(
                    'sku',
                    'like',
                    "%{$search}%"
                )
                    ->orWhere(
                        'color',
                        'like',
                        "%{$search}%"
                    )
                    ->orWhere(
                        'size',
                        'like',
                        "%{$search}%"
                    )
                    ->orWhereHas(
                        'product',
                        function ($product) use ($search) {

                            $product->where(
                                'name',
                                'like',
                                "%{$search}%"
                            )
                                ->orWhere(
                                    'sku',
                                    'like',
                                    "%{$search}%"
                                );
                        }
                    );
            });
        }

        /*
         * Category filter
         */

        if (!empty($filters['category'])) {

            $query->whereHas(
                'product',
                fn($product) => $product->where(
                    'category_id',
                    $filters['category']
                )
            );
        }

        /*
         * Colour and size filters
         */

        if (!empty($filters['color'])) {

            $query->where(
                'color',
                $filters['color']
            );
        }

        if (!empty($filters['size'])) {

            $query->where(
                'size',
                $filters['size']
            );
        }

        /*
         * Stock status filters
         */

        /*
 * Stock status filters
 */

        switch ($filters['status'] ?? null) {

            case 'in_stock':

                $query->inventoryActive()
                    ->whereRaw(
                        'stock - reserved_stock > low_stock_threshold'
                    );

                break;

            case 'low_stock':

                $query->inventoryActive()
                    ->whereRaw(
                        'stock - reserved_stock > 0'
                    )
                    ->whereRaw(
                        'stock - reserved_stock <= low_stock_threshold'
                    );

                break;

            case 'out_of_stock':

                $query->inventoryActive()
                    ->whereColumn(
                        'stock',
                        '<=',
                        'reserved_stock'
                    );

                break;

            case 'fully_reserved':

                $query->inventoryActive()
                    ->where('stock', '>', 0)
                    ->whereColumn(
                        'stock',
                        '=',
                        'reserved_stock'
                    );

                break;

            case 'inactive':

                $query->inventoryInactive();

                break;
        }

        return $query;
    }

    /*
    |--------------------------------------------------------------------------
    | Allowed Manual Adjustment Types
    |--------------------------------------------------------------------------
    */

    private function adjustmentTypes(): array
    {
        return [

            InventoryMovementType::Restock,

            InventoryMovementType::AdjustmentIncrease,

            InventoryMovementType::AdjustmentDecrease,

            InventoryMovementType::Damage,

            InventoryMovementType::Loss,

        ];
    }

    /*
    |--------------------------------------------------------------------------
    | Protect CSV Against Formula Injection
    |--------------------------------------------------------------------------
    */

    private function safeCsv(?string $value): string
    {
        $value = $value ?? '';

        if (
            preg_match('/^[\s\x00-\x1F]*[=+\-@]/u', $value)
            || preg_match('/^[\t\r\n]/', $value)
        ) {

            return "'" . $value;
        }

        return $value;
    }
}
