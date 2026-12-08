<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Services\AdminAuditService;
use App\Services\ProductImageService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

class CategoryController extends Controller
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

        $records = Category::query()
            ->withCount('products')
            ->when($search !== '', function ($query) use ($search) {
                $query->where('name', 'like', "%{$search}%");
            })
            ->orderBy('name')
            ->paginate(12)
            ->withQueryString();

        return view('admin.catalogue.index', [
            'records' => $records,
            'search' => $search,
            'module' => 'categories',
            'statistics' => [
                'total' => Category::count(),
                'active' => Category::where('is_active', true)->count(),
                'inactive' => Category::where('is_active', false)->count(),
            ],
        ]);
    }

    public function create()
    {
        return view('admin.catalogue.form', [
            'record' => new Category([
                'is_active' => true,
            ]),
            'module' => 'categories',
        ]);
    }

    public function store(Request $request)
    {
        return $this->save($request, new Category());
    }

    public function edit(Category $category)
    {
        return view('admin.catalogue.form', [
            'record' => $category,
            'module' => 'categories',
        ]);
    }

    public function update(
        Request $request,
        Category $category
    ) {
        return $this->save($request, $category);
    }

    private function save(
        Request $request,
        Category $category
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
                Rule::unique('categories', 'slug')
                    ->ignore($category->id),
            ],
            'description' => ['nullable', 'string', 'max:10000'],
            'is_active' => ['required', 'boolean'],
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
                'categories'
            );

            $data['image'] = $generated['medium_path'];
        }

        $creating = !$category->exists;

        try {
            DB::transaction(function () use (
                $request,
                $category,
                $data,
                $creating
            ) {
                $record = $creating
                    ? $category
                    : Category::query()
                        ->whereKey($category->id)
                        ->lockForUpdate()
                        ->firstOrFail();

                $previous = $record->getOriginal();

                $record->fill($data);
                $record->saveOrFail();

                $this->audit->record(
                    $request->user(),
                    $creating
                        ? 'category.created'
                        : 'category.updated',
                    ($creating ? 'Created' : 'Updated')
                        . ' category: ' . $record->name,
                    [
                        'category_id' => $record->id,
                        'previous' => $previous,
                        'current' => $record->getAttributes(),
                    ]
                );
            });

        } catch (Throwable $exception) {
            $this->images->deleteGeneratedFiles($generated);

            throw $exception;
        }

        // Category covers only require the medium version.
        $this->images->deleteGeneratedFiles([
            $generated['thumbnail_path'] ?? null,
            $generated['image_path'] ?? null,
        ]);

        return redirect()
            ->route('admin.categories.index')
            ->with(
                'success',
                $creating
                    ? 'Category created successfully.'
                    : 'Category updated successfully.'
            );
    }
}