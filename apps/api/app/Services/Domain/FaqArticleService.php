<?php

declare(strict_types=1);

namespace App\Services\Domain;

use App\Models\FaqArticle;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

if (!class_exists(FaqArticleService::class)) {
    /**
     * Manages the FAQ / knowledge base articles of the current tenant schema.
     */
    final class FaqArticleService
    {
        public const DEFAULT_PER_PAGE = 15;

        public const MAX_PER_PAGE = 100;

        /**
         * Minutes during which the same visitor (IP + user agent) counts only once per article.
         */
        public const VIEW_WINDOW_MINUTES = 30;

        private const BOT_PATTERN = '/bot|crawl|spider|slurp|curl|wget|python-requests|httpclient|headless|preview|monitor|facebookexternalhit/i';

        /**
         * @param array{search?: string|null, category_id?: int|null, tag?: string|null, is_published?: bool|null} $filters
         *
         * @return LengthAwarePaginator<int, FaqArticle>
         */
        public static function paginate(array $filters, bool $onlyPublished, int $perPage = self::DEFAULT_PER_PAGE): LengthAwarePaginator
        {
            $query = FaqArticle::query()
                ->with(['category:id,name', 'author:id,name', 'tags'])
                ->orderByDesc('updated_at')
                ->orderByDesc('id');

            if ($onlyPublished) {
                $query->where('is_published', true);
            }

            if (!$onlyPublished && isset($filters['is_published'])) {
                $query->where('is_published', (bool) $filters['is_published']);
            }

            if (isset($filters['category_id'])) {
                $query->where('category_id', (int) $filters['category_id']);
            }

            $tag = trim((string) ($filters['tag'] ?? ''));

            if ($tag !== '') {
                $query->withAnyTags([$tag]);
            }

            $search = trim((string) ($filters['search'] ?? ''));

            if ($search !== '') {
                static::applySearch($query, $search);
            }

            return $query->paginate(min(max($perPage, 1), static::MAX_PER_PAGE));
        }

        /**
         * Lookup by slug. Drafts are only returned when the reader may see them.
         */
        public static function findBySlug(string $slug, bool $onlyPublished): ?FaqArticle
        {
            $query = FaqArticle::query()
                ->with(['category:id,name', 'author:id,name', 'tags'])
                ->where('slug', $slug);

            if ($onlyPublished) {
                $query->where('is_published', true);
            }

            return $query->first();
        }

        /**
         * @param array<string, mixed> $data
         */
        public static function create(array $data, ?int $authorId): FaqArticle
        {
            $published = (bool) ($data['is_published'] ?? false);

            $slug = static::resolveSlug($data['slug'] ?? null, (string) $data['title']);

            return DB::transaction(static function () use ($data, $authorId, $published, $slug): FaqArticle {
                $article = FaqArticle::query()->create([
                    'title' => (string) $data['title'],
                    'slug' => $slug,
                    'summary' => $data['summary'] ?? null,
                    'content' => (string) $data['content'],
                    'category_id' => $data['category_id'] ?? null,
                    'author_id' => $authorId,
                    'is_published' => $published,
                    'published_at' => $published ? now() : null,
                ]);

                if (isset($data['tags'])) {
                    $article->syncTags($data['tags']);
                }

                return static::fresh($article);
            });
        }

        /**
         * @param array<string, mixed> $data
         */
        public static function update(FaqArticle $article, array $data): FaqArticle
        {
            return DB::transaction(static function () use ($article, $data): FaqArticle {
                $fillable = array_intersect_key($data, array_flip(['title', 'summary', 'content', 'category_id']));

                $article->fill($fillable);

                if (!empty($data['slug'])) {
                    $article->slug = (string) $data['slug'];
                }

                if (array_key_exists('is_published', $data)) {
                    static::applyPublication($article, (bool) $data['is_published']);
                }

                $article->save();

                if (array_key_exists('tags', $data)) {
                    $article->syncTags($data['tags'] ?? []);
                }

                return static::fresh($article);
            });
        }

        public static function publish(FaqArticle $article): FaqArticle
        {
            static::applyPublication($article, true);
            $article->save();

            return static::fresh($article);
        }

        public static function unpublish(FaqArticle $article): FaqArticle
        {
            static::applyPublication($article, false);
            $article->save();

            return static::fresh($article);
        }

        public static function delete(FaqArticle $article): void
        {
            DB::transaction(static function () use ($article): void {
                $article->detachTags($article->tags);
                $article->delete();
            });
        }

        /**
         * Counts a view unless it comes from a bot or repeats the same visitor inside the window.
         * Only published articles are counted. Returns whether the counter was incremented.
         */
        public static function registerView(FaqArticle $article, ?string $ip, ?string $userAgent): bool
        {
            if (!$article->is_published) {
                return false;
            }

            if (static::isBot($userAgent)) {
                return false;
            }

            // The fingerprint is hashed so raw IP addresses are never stored.
            if (!static::claimViewSlot($article, sha1((string) $ip . '|' . (string) $userAgent))) {
                return false;
            }

            FaqArticle::query()->whereKey($article->getKey())->increment('views_count');
            $article->views_count++;

            return true;
        }

        /**
         * Atomically records the visitor for the article. Returns true only for a first visit or for a visit
         * after the window elapsed (tenant schema table, so it does not depend on the cache driver).
         */
        private static function claimViewSlot(FaqArticle $article, string $visitorHash): bool
        {
            $now = now();

            $inserted = DB::table('faq_article_views')->insertOrIgnore([
                'faq_article_id' => $article->getKey(),
                'visitor_hash' => $visitorHash,
                'viewed_at' => $now,
            ]);

            if ($inserted > 0) {
                return true;
            }

            $renewed = DB::table('faq_article_views')
                ->where('faq_article_id', $article->getKey())
                ->where('visitor_hash', $visitorHash)
                ->where('viewed_at', '<=', $now->copy()->subMinutes(static::VIEW_WINDOW_MINUTES))
                ->update(['viewed_at' => $now]);

            return $renewed > 0;
        }

        public static function isBot(?string $userAgent): bool
        {
            $agent = trim((string) $userAgent);

            if ($agent === '') {
                return true;
            }

            return preg_match(static::BOT_PATTERN, $agent) === 1;
        }

        private static function applyPublication(FaqArticle $article, bool $published): void
        {
            if ($published && !$article->is_published) {
                $article->published_at = now();
            }

            if (!$published) {
                $article->published_at = null;
            }

            $article->is_published = $published;
        }

        private static function resolveSlug(mixed $requested, string $title): string
        {
            if (is_string($requested) && $requested !== '') {
                return $requested;
            }

            $base = Str::slug($title);

            if ($base === '') {
                $base = 'article';
            }

            $slug = $base;
            $suffix = 2;

            while (FaqArticle::query()->where('slug', $slug)->exists()) {
                $slug = $base . '-' . $suffix;
                $suffix++;
            }

            return $slug;
        }

        private static function fresh(FaqArticle $article): FaqArticle
        {
            return $article->refresh()->load(['category:id,name', 'author:id,name', 'tags']);
        }

        /**
         * Simple search across title, summary, content, category name and tag names.
         *
         * @param Builder<FaqArticle> $query
         */
        private static function applySearch(Builder $query, string $term): void
        {
            $escaped = addcslashes($term, '%_\\');
            $like = '%' . $escaped . '%';

            $query->where(static function (Builder $sub) use ($like, $escaped): void {
                $sub->where('title', 'ilike', $like)
                    ->orWhere('summary', 'ilike', $like)
                    ->orWhere('content', 'ilike', $like)
                    ->orWhereHas('category', static fn (Builder $category): Builder => $category->where('name', 'ilike', $like))
                    ->orWhereHas('tags', static fn (Builder $tags): Builder => $tags->containing($escaped));
            });
        }
    }
}
