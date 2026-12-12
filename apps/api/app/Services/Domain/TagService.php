<?php

declare(strict_types=1);

namespace App\Services\Domain;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Validation\ValidationException;
use Spatie\Tags\Tag;

if (!class_exists(TagService::class)) {
    /**
     * Manages the free-form tags (spatie/laravel-tags) of the current tenant schema.
     */
    final class TagService
    {
        public const DEFAULT_PER_PAGE = 30;

        public const MAX_PER_PAGE = 100;

        /**
         * @return LengthAwarePaginator<int, Tag>
         */
        public static function paginate(?string $search, int $perPage = self::DEFAULT_PER_PAGE): LengthAwarePaginator
        {
            $query = Tag::query()->orderBy('id');

            $term = trim((string) $search);

            if ($term !== '') {
                $query->containing(addcslashes($term, '%_\\'));
            }

            return $query->paginate(min(max($perPage, 1), static::MAX_PER_PAGE));
        }

        /**
         * @throws ValidationException
         */
        public static function create(string $name): Tag
        {
            $name = trim($name);

            if (static::findByName($name) !== null) {
                throw ValidationException::withMessages([
                    'name' => ['The tag already exists.'],
                ]);
            }

            /** @var Tag $tag */
            $tag = Tag::findOrCreate($name);

            return $tag;
        }

        public static function delete(Tag $tag): void
        {
            $tag->delete();
        }

        /**
         * Case-insensitive lookup in the current locale.
         */
        public static function findByName(string $name): ?Tag
        {
            $grammar = Tag::query()->getQuery()->getGrammar();
            $column = $grammar->wrap('name->' . Tag::getLocale());

            return Tag::query()
                ->whereRaw('lower(' . $column . ') = ?', [mb_strtolower(trim($name))])
                ->first();
        }
    }
}
