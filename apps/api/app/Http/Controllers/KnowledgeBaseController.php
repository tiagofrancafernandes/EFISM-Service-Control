<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\KnowledgeBaseArticle;
use App\Services\KnowledgeBaseService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class KnowledgeBaseController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $tenantId = $this->resolveTenantId($request);

        $articles = KnowledgeBaseService::searchArticles($tenantId, [
            'q' => $request->query('q'),
            'group_id' => $request->query('group_id'),
            'tag' => $request->query('tag'),
            'only_published' => $request->boolean('only_published', true),
            'per_page' => $request->query('per_page', 15),
        ]);

        return response()->json($articles);
    }

    public function show(Request $request, string $slug): JsonResponse
    {
        $tenantId = $this->resolveTenantId($request);

        $article = KnowledgeBaseArticle::query()
            ->with(['group:id,name,slug,icon', 'tags'])
            ->when($tenantId !== null, fn ($q) => $q->where('tenant_id', $tenantId))
            ->where('slug', $slug)
            ->firstOrFail();

        $article->increment('views_count');

        return response()->json(['data' => $article]);
    }

    public function groups(Request $request): JsonResponse
    {
        $tenantId = $this->resolveTenantId($request);
        $groups = KnowledgeBaseService::listGroups($tenantId);

        return response()->json(['data' => $groups]);
    }

    public function storeGroup(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'slug' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'icon' => ['nullable', 'string', 'max:100'],
            'sort_order' => ['nullable', 'integer'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $tenantId = $this->resolveTenantId($request);
        $group = KnowledgeBaseService::createGroup($tenantId, $validated);

        return response()->json(['data' => $group], 201);
    }

    public function storeArticle(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'slug' => ['nullable', 'string', 'max:255'],
            'group_id' => ['nullable', 'integer', 'exists:knowledge_base_groups,id'],
            'summary' => ['nullable', 'string'],
            'content' => ['required', 'string'],
            'is_published' => ['nullable', 'boolean'],
            'tags' => ['nullable', 'array'],
            'tags.*' => ['string', 'max:100'],
        ]);

        $tenantId = $this->resolveTenantId($request);
        $article = KnowledgeBaseService::createArticle(
            $tenantId,
            (int) $request->user()->id,
            $validated
        );

        return response()->json(['data' => $article], 201);
    }

    private function resolveTenantId(Request $request): ?string
    {
        $headerTenant = $request->header('X-Tenant-ID');

        if (is_string($headerTenant) && $headerTenant !== '') {
            return $headerTenant;
        }

        $queryTenant = $request->query('tenant_id');

        if (is_string($queryTenant) && $queryTenant !== '') {
            return $queryTenant;
        }

        return null;
    }
}
