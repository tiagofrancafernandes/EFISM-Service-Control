<?php

declare(strict_types=1);

namespace App\Services\Domain;

use App\Enums\UserRole;
use App\Models\Department;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

if (!class_exists(DepartmentService::class)) {
    /**
     * Manages departments (ticket queues) and their staff of the current tenant schema.
     */
    final class DepartmentService
    {
        public const DEFAULT_PER_PAGE = 15;

        public const MAX_PER_PAGE = 100;

        /**
         * @param array{search?: string|null, is_active?: bool|null} $filters
         * @param User|null $memberOf When set, only the departments this user belongs to are listed
         *
         * @return LengthAwarePaginator<int, Department>
         */
        public static function paginate(array $filters, ?User $memberOf = null, int $perPage = self::DEFAULT_PER_PAGE): LengthAwarePaginator
        {
            $query = Department::query()->orderBy('name')->orderBy('id');

            if ($memberOf !== null) {
                $query->whereIn('id', $memberOf->departments()->select('departments.id'));
            }

            $search = trim((string) ($filters['search'] ?? ''));

            if ($search !== '') {
                $term = '%' . addcslashes($search, '%_\\') . '%';

                $query->where(static function ($builder) use ($term): void {
                    $builder->where('name', 'ilike', $term)
                        ->orWhere('slug', 'ilike', $term)
                        ->orWhere('email', 'ilike', $term);
                });
            }

            if (isset($filters['is_active'])) {
                $query->where('is_active', (bool) $filters['is_active']);
            }

            return $query->paginate(min(max($perPage, 1), static::MAX_PER_PAGE));
        }

        /**
         * The department used to open tickets automatically (e.g. by e-mail).
         */
        public static function defaultDepartment(): ?Department
        {
            return Department::query()->where('is_default', true)->where('is_active', true)->first();
        }

        /**
         * @param array<string, mixed> $data
         *
         * @throws ValidationException
         */
        public static function create(array $data): Department
        {
            static::guardDefaultIsActive($data);

            return DB::transaction(static function () use ($data): Department {
                if (($data['is_default'] ?? false) === true) {
                    static::clearDefault();
                }

                return Department::query()->create($data)->refresh();
            });
        }

        /**
         * @param array<string, mixed> $data
         *
         * @throws ValidationException
         */
        public static function update(Department $department, array $data): Department
        {
            static::guardDefaultIsActive(array_merge($department->only(['is_active', 'is_default']), $data));
            static::guardDefaultNotUnset($department, $data);

            return DB::transaction(static function () use ($department, $data): Department {
                if (($data['is_default'] ?? false) === true) {
                    static::clearDefault($department);
                }

                $department->fill($data);
                $department->save();

                return $department->refresh();
            });
        }

        /**
         * @throws ValidationException
         */
        public static function delete(Department $department): void
        {
            if ($department->is_default) {
                throw ValidationException::withMessages([
                    'department' => ['The default department cannot be deleted. Choose another default first.'],
                ]);
            }

            if (static::hasLinkedTickets($department)) {
                throw ValidationException::withMessages([
                    'department' => ['The department has linked tickets and cannot be deleted. Deactivate it instead.'],
                ]);
            }

            $department->delete();
        }

        /**
         * Replaces the staff of a department. Clients cannot be assigned to departments.
         *
         * @param list<int> $userIds
         *
         * @throws ValidationException
         */
        public static function syncUsers(Department $department, array $userIds): Department
        {
            static::guardStaffOnly($userIds, 'user_ids');

            $department->users()->sync($userIds);

            return $department->load('users');
        }

        /**
         * Replaces the departments of a staff member. Used by the user management endpoints.
         *
         * @param list<int> $departmentIds
         *
         * @throws ValidationException
         */
        public static function syncDepartmentsOfUser(User $user, array $departmentIds): void
        {
            if ($user->hasRole(UserRole::CLIENT->value) && $departmentIds !== []) {
                throw ValidationException::withMessages([
                    'department_ids' => ['Clients cannot be assigned to departments.'],
                ]);
            }

            $user->departments()->sync($departmentIds);
        }

        /**
         * @param list<int> $userIds
         *
         * @throws ValidationException
         */
        protected static function guardStaffOnly(array $userIds, string $field): void
        {
            if ($userIds === []) {
                return;
            }

            $hasClient = User::query()
                ->whereIn('id', $userIds)
                ->role(UserRole::CLIENT->value)
                ->exists();

            if (!$hasClient) {
                return;
            }

            throw ValidationException::withMessages([
                $field => ['Clients cannot be assigned to departments.'],
            ]);
        }

        /**
         * @param array<string, mixed> $attributes
         *
         * @throws ValidationException
         */
        protected static function guardDefaultIsActive(array $attributes): void
        {
            $isDefault = (bool) ($attributes['is_default'] ?? false);
            $isActive = (bool) ($attributes['is_active'] ?? true);

            if (!$isDefault) {
                return;
            }

            if ($isActive) {
                return;
            }

            throw ValidationException::withMessages([
                'is_active' => ['The default department must be active.'],
            ]);
        }

        /**
         * @param array<string, mixed> $data
         *
         * @throws ValidationException
         */
        protected static function guardDefaultNotUnset(Department $department, array $data): void
        {
            if (!$department->is_default) {
                return;
            }

            if (!array_key_exists('is_default', $data)) {
                return;
            }

            if ($data['is_default'] === true) {
                return;
            }

            throw ValidationException::withMessages([
                'is_default' => ['Choose another default department instead of unsetting this one.'],
            ]);
        }

        protected static function clearDefault(?Department $except = null): void
        {
            $query = Department::query()->where('is_default', true);

            if ($except !== null) {
                $query->whereKeyNot($except->getKey());
            }

            $query->update(['is_default' => false]);
        }

        /**
         * The tickets table is created by a later task (004-01); until then nothing can be linked.
         */
        public static function hasLinkedTickets(Department $department): bool
        {
            if (!Schema::hasTable('tickets')) {
                return false;
            }

            if (!Schema::hasColumn('tickets', 'department_id')) {
                return false;
            }

            return DB::table('tickets')->where('department_id', $department->getKey())->exists();
        }
    }
}
