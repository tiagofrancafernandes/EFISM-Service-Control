<?php

declare(strict_types=1);

namespace App\Services\Domain;

use App\Models\Category;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

if (!class_exists(CategoryService::class)) {
    /**
     * Manages the category tree (Category > Subcategory > Item) of the current tenant schema.
     */
    final class CategoryService
    {
        public const DEFAULT_PER_PAGE = 15;

        public const MAX_PER_PAGE = 100;

        public const MAX_DEPTH = 3;

        /**
         * @param array{search?: string|null, is_active?: bool|null, parent_id?: int|null, root?: bool|null, level?: int|null} $filters
         *
         * @return LengthAwarePaginator<int, Category>
         */
        public static function paginate(array $filters, int $perPage = self::DEFAULT_PER_PAGE): LengthAwarePaginator
        {
            $query = Category::query()->orderBy('level')->orderBy('name')->orderBy('id');

            $search = trim((string) ($filters['search'] ?? ''));

            if ($search !== '') {
                $query->where('name', 'ilike', '%' . addcslashes($search, '%_\\') . '%');
            }

            if (isset($filters['is_active'])) {
                $query->where('is_active', (bool) $filters['is_active']);
            }

            if (isset($filters['parent_id'])) {
                $query->where('parent_id', (int) $filters['parent_id']);
            }

            if (!empty($filters['root'])) {
                $query->whereNull('parent_id');
            }

            if (isset($filters['level'])) {
                $query->where('level', (int) $filters['level']);
            }

            return $query->paginate(min(max($perPage, 1), static::MAX_PER_PAGE));
        }

        /**
         * @param array<string, mixed> $data
         *
         * @throws ValidationException
         */
        public static function create(array $data): Category
        {
            $parent = static::findParent($data['parent_id'] ?? null);
            $level = static::levelUnder($parent);

            if ($level > static::MAX_DEPTH) {
                throw static::depthException();
            }

            $data['parent_id'] = $parent?->getKey();
            $data['level'] = $level;

            return Category::query()->create($data)->refresh();
        }

        /**
         * @param array<string, mixed> $data
         *
         * @throws ValidationException
         */
        public static function update(Category $category, array $data): Category
        {
            $moves = array_key_exists('parent_id', $data);

            if (!$moves) {
                $category->fill($data);
                $category->save();

                return $category->refresh();
            }

            $newParent = static::findParent($data['parent_id']);

            return DB::transaction(static function () use ($category, $data, $newParent): Category {
                static::guardMove($category, $newParent);

                $newLevel = static::levelUnder($newParent);
                $offset = $newLevel - $category->level;

                $category->fill($data);
                $category->parent_id = $newParent?->getKey();
                $category->level = $newLevel;
                $category->save();

                if ($offset !== 0) {
                    static::shiftDescendants($category, $offset);
                }

                return $category->refresh();
            });
        }

        /**
         * @throws ValidationException
         */
        public static function delete(Category $category): void
        {
            if ($category->children()->exists()) {
                throw ValidationException::withMessages([
                    'category' => ['The category has subcategories and cannot be deleted.'],
                ]);
            }

            if (static::hasLinkedTickets($category)) {
                throw ValidationException::withMessages([
                    'category' => ['The category has linked tickets and cannot be deleted. Deactivate it instead.'],
                ]);
            }

            $category->delete();
        }

        /**
         * Number of levels in the subtree rooted at the category, including the category itself.
         */
        public static function subtreeHeight(Category $category): int
        {
            $deepest = static::descendantsQuery($category)->max('level');

            if ($deepest === null) {
                return 1;
            }

            return (int) $deepest - $category->level + 1;
        }

        /**
         * The tickets table is created by a later task (004-01); until then nothing can be linked.
         */
        public static function hasLinkedTickets(Category $category): bool
        {
            if (!Schema::hasTable('tickets')) {
                return false;
            }

            if (!Schema::hasColumn('tickets', 'category_id')) {
                return false;
            }

            return DB::table('tickets')->where('category_id', $category->getKey())->exists();
        }

        private static function findParent(mixed $parentId): ?Category
        {
            if ($parentId === null) {
                return null;
            }

            return Category::query()->findOrFail((int) $parentId);
        }

        private static function levelUnder(?Category $parent): int
        {
            if ($parent === null) {
                return 1;
            }

            return $parent->level + 1;
        }

        /**
         * @throws ValidationException
         */
        private static function guardMove(Category $category, ?Category $newParent): void
        {
            if ($newParent === null) {
                return;
            }

            if ($newParent->getKey() === $category->getKey()) {
                throw ValidationException::withMessages([
                    'parent_id' => ['A category cannot be its own parent.'],
                ]);
            }

            if (static::descendantsQuery($category)->whereKey($newParent->getKey())->exists()) {
                throw ValidationException::withMessages([
                    'parent_id' => ['A category cannot be moved under one of its own descendants.'],
                ]);
            }

            $deepestLevel = static::levelUnder($newParent) + static::subtreeHeight($category) - 1;

            if ($deepestLevel > static::MAX_DEPTH) {
                throw static::depthException();
            }
        }

        private static function shiftDescendants(Category $category, int $offset): void
        {
            static::descendantsQuery($category)->update([
                'level' => DB::raw('level + ' . $offset),
            ]);
        }

        /**
         * @return Builder<Category>
         */
        private static function descendantsQuery(Category $category): Builder
        {
            // The tree has at most three levels, so descendants are collected level by level.
            $ids = [];
            $currentIds = [$category->getKey()];

            for ($depth = 1; $depth < static::MAX_DEPTH; $depth++) {
                $currentIds = Category::query()->whereIn('parent_id', $currentIds)->pluck('id')->all();

                if ($currentIds === []) {
                    break;
                }

                $ids = array_merge($ids, $currentIds);
            }

            return Category::query()->whereIn('id', $ids);
        }

        private static function depthException(): ValidationException
        {
            return ValidationException::withMessages([
                'parent_id' => ['Categories support at most ' . static::MAX_DEPTH . ' levels (category, subcategory and item).'],
            ]);
        }
    }
}
