<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Collection;
use App\Services\AdminAuditService;
use App\Services\ProductImageService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Throwable;

class CollectionController extends Controller
{
    public function __construct(
        private ProductImageService $images,
        private AdminAuditService $audit
    ) {}

    public function index(Request $request)
    {
        $search = trim($request->validate([
            'search' => ['nullable', 'string', 'max:100'],
        ])['search'] ?? '');

        $records = Collection::query()
            ->withCount('products')
            ->when($search !== '', function ($query) use ($search) {
                $query->where('name', 'like', "%{$search}%");
            })
            ->ordered()
            ->paginate(12)
            ->withQueryString();

        return view('admin.catalogue.index', [
            'records' => $records,
            'search' => $search,
            'module' => 'collections',
            'statistics' => [
                'total' => Collection::count(),
                'active' => Collection::where('is_active', true)->count(),
                'inactive' => Collection::where('is_active', false)->count(),
            ],
        ]);
    }

    public function create()
    {
        return view('admin.catalogue.form', [
            'record' => new Collection([
                'is_active' => true,
                'is_featured' => false,
                'sort_order' => 0,
            ]),
            'module' => 'collections',
        ]);
    }

    public function store(Request $request)
    {
        return $this->save($request, new Collection());
    }

    public function edit(Collection $collection)
    {
        return view('admin.catalogue.form', [
            'record' => $collection,
            'module' => 'collections',
        ]);
    }

    public function update(
        Request $request,
        Collection $collection
    ) {
        return $this->save($request, $collection);
    }

    private function save(
        Request $request,
        Collection $collection
    ) {
        $request->merge([
            'name' => trim((string) $request->input('name')),
            'slug' => Str::slug(
                $request->input('slug')
                    ?: $request->input('name', '')
            ),
        ]);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'slug' => [
                'required',
                'string',
                'max:255',
                Rule::unique('collections', 'slug')
                    ->ignore($collection->id),
            ],
            'description' => ['nullable', 'string', 'max:10000'],
            'is_active' => ['required', 'boolean'],
            'is_featured' => ['required', 'boolean'],
            'sort_order' => ['required', 'integer', 'min:0', 'max:100000'],
            'meta_title' => ['nullable', 'string', 'max:255'],
            'meta_description' => ['nullable', 'string', 'max:500'],
            'image' => [
                'nullable',
                'file',
                'mimes:jpg,jpeg,png,webp',
                'max:10240',
            ],
        ]);

        unset($data['image']);

        $generated = [];

        if ($request->hasFile('image')) {
            $generated = $this->images->process(
                $request->file('image'),
                'collections'
            );

            $data['image'] = $generated['image_path'];
        }

        $creating = !$collection->exists;

        try {
            DB::transaction(function () use (
                $request,
                $collection,
                $data,
                $creating
            ) {
                $record = $creating
                    ? $collection
                    : Collection::query()
                        ->whereKey($collection->id)
                        ->lockForUpdate()
                        ->firstOrFail();

                $previous = $record->getOriginal();

                $record->fill($data);
                $record->saveOrFail();

                // Keep the legacy collection attribute synchronized.
                if (!$creating && $record->wasChanged('name')) {
                    DB::table('products')
                        ->where('collection_id', $record->id)
                        ->update([
                            'collection' => $record->name,
                            'updated_at' => now(),
                        ]);
                }

                $this->audit->record(
                    $request->user(),
                    $creating
                        ? 'collection.created'
                        : 'collection.updated',
                    ($creating ? 'Created' : 'Updated')
                        . ' collection: ' . $record->name,
                    [
                        'collection_id' => $record->id,
                        'previous' => $previous,
                        'current' => $record->getAttributes(),
                    ]
                );
            });

        } catch (Throwable $exception) {
            $this->images->deleteGeneratedFiles($generated);

            throw $exception;
        }

        $this->images->deleteGeneratedFiles([
            $generated['thumbnail_path'] ?? null,
            $generated['medium_path'] ?? null,
        ]);

        return redirect()
            ->route('admin.collections.index')
            ->with(
                'success',
                $creating
                    ? 'Collection created successfully.'
                    : 'Collection updated successfully.'
            );
    }
}