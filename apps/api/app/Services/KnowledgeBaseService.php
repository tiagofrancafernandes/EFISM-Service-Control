<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\KnowledgeBaseArticle;
use App\Models\KnowledgeBaseGroup;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Str;

if (!class_exists(KnowledgeBaseService::class)) {
    final class KnowledgeBaseService
    {
        /**
         * Broad search for knowledge base articles scoped by tenant.
         *
         * @param array<string, mixed> $filters
         */
        public static function searchArticles(?string $tenantId, array $filters = []): LengthAwarePaginator
        {
            $query = KnowledgeBaseArticle::query()
                ->with(['group:id,name,slug,icon', 'tags'])
                ->when($tenantId !== null, fn (Builder $q): Builder => $q->where('tenant_id', $tenantId));

            if (isset($filters['only_published']) && (bool) $filters['only_published']) {
                $query->where('is_published', true);
            }

            if (isset($filters['group_id']) && is_numeric($filters['group_id'])) {
                $query->where('group_id', (int) $filters['group_id']);
            }

            if (isset($filters['tag']) && is_string($filters['tag']) && $filters['tag'] !== '') {
                $query->withAnyTags([$filters['tag']]);
            }

            $search = isset($filters['q']) && is_string($filters['q']) ? trim($filters['q']) : '';

            if ($search !== '') {
                static::applyBroadSearch($query, $search);
            }

            $perPage = isset($filters['per_page']) && is_numeric($filters['per_page'])
                ? min(max((int) $filters['per_page'], 1), 100)
                : 15;

            return $query->orderByDesc('updated_at')->paginate($perPage);
        }

        /**
         * List active knowledge base groups for a tenant.
         *
         * @return Collection<int, KnowledgeBaseGroup>
         */
        public static function listGroups(?string $tenantId, bool $onlyActive = true): Collection
        {
            return KnowledgeBaseGroup::query()
                ->when($tenantId !== null, fn (Builder $q): Builder => $q->where('tenant_id', $tenantId))
                ->when($onlyActive, fn (Builder $q): Builder => $q->where('is_active', true))
                ->withCount(['articles' => fn (Builder $q): Builder => $q->where('is_published', true)])
                ->orderBy('sort_order')
                ->orderBy('name')
                ->get();
        }

        /**
         * Create a new knowledge base article with optional tags.
         *
         * @param array<string, mixed> $data
         */
        public static function createArticle(?string $tenantId, int $authorId, array $data): KnowledgeBaseArticle
        {
            $slug = isset($data['slug']) && is_string($data['slug']) && $data['slug'] !== ''
                ? Str::slug($data['slug'])
                : Str::slug((string) $data['title']) . '-' . Str::lower(Str::random(5));

            $article = KnowledgeBaseArticle::create([
                'tenant_id' => $tenantId,
                'group_id' => $data['group_id'] ?? null,
                'author_id' => $authorId,
                'title' => (string) $data['title'],
                'slug' => $slug,
                'summary' => $data['summary'] ?? null,
                'content' => (string) $data['content'],
                'is_published' => (bool) ($data['is_published'] ?? false),
            ]);

            if (isset($data['tags']) && is_array($data['tags'])) {
                $article->syncTags($data['tags']);
            }

            return $article->load(['group', 'tags']);
        }

        /**
         * Create a new knowledge base group.
         *
         * @param array<string, mixed> $data
         */
        public static function createGroup(?string $tenantId, array $data): KnowledgeBaseGroup
        {
            $slug = isset($data['slug']) && is_string($data['slug']) && $data['slug'] !== ''
                ? Str::slug($data['slug'])
                : Str::slug((string) $data['name']);

            return KnowledgeBaseGroup::create([
                'tenant_id' => $tenantId,
                'name' => (string) $data['name'],
                'slug' => $slug,
                'description' => $data['description'] ?? null,
                'icon' => $data['icon'] ?? 'tabler:book',
                'sort_order' => (int) ($data['sort_order'] ?? 0),
                'is_active' => (bool) ($data['is_active'] ?? true),
            ]);
        }

        /**
         * Apply broad search across title, summary, content, group name, and tags.
         */
        private static function applyBroadSearch(Builder $query, string $term): void
        {
            $likeTerm = '%' . $term . '%';

            $query->where(function (Builder $sub) use ($likeTerm): void {
                $sub->where('title', 'like', $likeTerm)
                    ->orWhere('summary', 'like', $likeTerm)
                    ->orWhere('content', 'like', $likeTerm)
                    ->orWhereHas('group', fn (Builder $g): Builder => $g->where('name', 'like', $likeTerm))
                    ->orWhereHas('tags', fn (Builder $t): Builder => $t->where('name', 'like', $likeTerm));
            });
        }
    }
}
