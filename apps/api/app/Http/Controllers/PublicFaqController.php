<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Resources\FaqArticleResource;
use App\Models\Category;
use App\Services\Domain\FaqArticleService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Unauthenticated read access to the published FAQ of the identified tenant. Drafts never leave this controller.
 */
class PublicFaqController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $request->validate([
            'search' => ['sometimes', 'nullable', 'string', 'max:255'],
            'category_id' => ['sometimes', 'integer', 'min:1'],
            'tag' => ['sometimes', 'nullable', 'string', 'max:100'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:' . FaqArticleService::MAX_PER_PAGE],
        ]);

        $articles = FaqArticleService::paginate(
            [
                'search' => $request->input('search'),
                'category_id' => $request->has('category_id') ? $request->integer('category_id') : null,
                'tag' => $request->input('tag'),
            ],
            true,
            (int) $request->input('per_page', FaqArticleService::DEFAULT_PER_PAGE),
        );

        return FaqArticleResource::collection($articles);
    }

    public function show(Request $request, string $slug): FaqArticleResource
    {
        $article = FaqArticleService::findBySlug($slug, true);

        if ($article === null) {
            abort(404, 'Article not found.');
        }

        FaqArticleService::registerView($article, $request->ip(), $request->userAgent());

        return new FaqArticleResource($article);
    }

    /**
     * Active categories that have at least one published article, with the published count.
     */
    public function categories(): JsonResponse
    {
        $categories = Category::query()
            ->where('is_active', true)
            ->whereHas('faqArticles', static fn ($query) => $query->where('is_published', true))
            ->withCount(['faqArticles as articles_count' => static fn ($query) => $query->where('is_published', true)])
            ->orderBy('name')
            ->get(['id', 'name']);

        return response()->json(['data' => $categories]);
    }
}
