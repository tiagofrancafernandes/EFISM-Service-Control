<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\CategoryRequest;
use App\Http\Resources\CategoryResource;
use App\Models\Category;
use App\Services\Domain\CategoryService;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class CategoryController extends Controller
{
    use AuthorizesRequests;

    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', Category::class);

        $request->validate([
            'search' => ['sometimes', 'nullable', 'string', 'max:255'],
            'is_active' => ['sometimes', 'boolean'],
            'parent_id' => ['sometimes', 'integer', 'min:1'],
            'root' => ['sometimes', 'boolean'],
            'level' => ['sometimes', 'integer', 'min:1', 'max:' . CategoryService::MAX_DEPTH],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:' . CategoryService::MAX_PER_PAGE],
        ]);

        $categories = CategoryService::paginate(
            [
                'search' => $request->input('search'),
                'is_active' => $request->has('is_active') ? $request->boolean('is_active') : null,
                'parent_id' => $request->has('parent_id') ? $request->integer('parent_id') : null,
                'root' => $request->boolean('root'),
                'level' => $request->has('level') ? $request->integer('level') : null,
            ],
            (int) $request->input('per_page', CategoryService::DEFAULT_PER_PAGE),
        );

        return CategoryResource::collection($categories);
    }

    public function store(CategoryRequest $request): JsonResponse
    {
        $this->authorize('create', Category::class);

        $category = CategoryService::create($request->validated());

        return (new CategoryResource($category))->response()->setStatusCode(201);
    }

    public function show(Category $category): CategoryResource
    {
        $this->authorize('view', $category);

        return new CategoryResource($category);
    }

    public function update(CategoryRequest $request, Category $category): CategoryResource
    {
        $this->authorize('update', $category);

        return new CategoryResource(CategoryService::update($category, $request->validated()));
    }

    public function destroy(Category $category): JsonResponse
    {
        $this->authorize('delete', $category);

        CategoryService::delete($category);

        return response()->json(['message' => 'Category deleted.']);
    }
}
