<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\FaqArticleRequest;
use App\Http\Resources\FaqArticleResource;
use App\Models\FaqArticle;
use App\Services\Domain\FaqArticleService;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class FaqArticleController extends Controller
{
    use AuthorizesRequests;

    /**
     * Readers (client, agent, technician) only ever receive published articles; FAQ managers also see drafts.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', FaqArticle::class);

        $request->validate([
            'search' => ['sometimes', 'nullable', 'string', 'max:255'],
            'category_id' => ['sometimes', 'integer', 'min:1'],
            'tag' => ['sometimes', 'nullable', 'string', 'max:100'],
            'is_published' => ['sometimes', 'boolean'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:' . FaqArticleService::MAX_PER_PAGE],
        ]);

        $articles = FaqArticleService::paginate(
            [
                'search' => $request->input('search'),
                'category_id' => $request->has('category_id') ? $request->integer('category_id') : null,
                'tag' => $request->input('tag'),
                'is_published' => $request->has('is_published') ? $request->boolean('is_published') : null,
            ],
            !$request->user()->can('viewDrafts', FaqArticle::class),
            (int) $request->input('per_page', FaqArticleService::DEFAULT_PER_PAGE),
        );

        return FaqArticleResource::collection($articles);
    }

    public function show(Request $request, string $slug): FaqArticleResource
    {
        $this->authorize('viewAny', FaqArticle::class);

        $onlyPublished = !$request->user()->can('viewDrafts', FaqArticle::class);
        $article = FaqArticleService::findBySlug($slug, $onlyPublished);

        if ($article === null) {
            abort(404, 'Article not found.');
        }

        FaqArticleService::registerView($article, $request->ip(), $request->userAgent());

        return new FaqArticleResource($article);
    }

    public function store(FaqArticleRequest $request): JsonResponse
    {
        $this->authorize('create', FaqArticle::class);

        $article = FaqArticleService::create($request->validated(), (int) $request->user()->getKey());

        return (new FaqArticleResource($article))->response()->setStatusCode(201);
    }

    public function update(FaqArticleRequest $request, FaqArticle $article): FaqArticleResource
    {
        $this->authorize('update', $article);

        return new FaqArticleResource(FaqArticleService::update($article, $request->validated()));
    }

    public function publish(FaqArticle $article): FaqArticleResource
    {
        $this->authorize('update', $article);

        return new FaqArticleResource(FaqArticleService::publish($article));
    }

    public function unpublish(FaqArticle $article): FaqArticleResource
    {
        $this->authorize('update', $article);

        return new FaqArticleResource(FaqArticleService::unpublish($article));
    }

    public function destroy(FaqArticle $article): JsonResponse
    {
        $this->authorize('delete', $article);

        FaqArticleService::delete($article);

        return response()->json(['message' => 'Article deleted.']);
    }
}
