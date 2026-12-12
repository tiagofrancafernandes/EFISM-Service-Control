<?php

declare(strict_types=1);

namespace App\Services\Domain;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\ValidationException;

if (!class_exists(TenantUserService::class)) {
    /**
     * Manages the users of the current tenant schema. Requires tenancy to be initialized.
     */
    final class TenantUserService
    {
        /**
         * @return Collection<int, User>
         */
        public static function list(?string $role = null): Collection
        {
            $query = User::query()->with('roles')->orderBy('name');

            if ($role !== null) {
                $query->role($role);
            }

            return $query->get();
        }

        /**
         * @param array{name: string, email: string, password: string, role: string, customer_id?: int|null, department_ids?: list<int>} $data
         *
         * @throws ValidationException
         */
        public static function create(array $data): User
        {
            static::guardAssignments((string) $data['role'], $data);

            $user = User::query()->create([
                'name' => $data['name'],
                'email' => $data['email'],
                'password' => $data['password'],
                'email_verified_at' => now(),
            ]);

            $user->syncRoles([$data['role']]);

            static::applyAssignments($user, $data);

            return $user->load(['roles', 'departments']);
        }

        /**
         * @param array<string, mixed> $data
         *
         * @throws ValidationException
         */
        public static function update(User $user, array $data): User
        {
            if (array_key_exists('role', $data)) {
                static::guardLastAdmin($user, (string) $data['role']);
            }

            $effectiveRole = array_key_exists('role', $data) ? (string) $data['role'] : (string) $user->getRoleNames()->first();

            static::guardAssignments($effectiveRole, $data);

            $user->fill(array_intersect_key($data, array_flip(['name', 'email', 'password'])));
            $user->save();

            if (array_key_exists('role', $data)) {
                $user->syncRoles([(string) $data['role']]);
                static::resetAssignmentsForRole($user, (string) $data['role'], $data);
            }

            static::applyAssignments($user, $data);

            return $user->load(['roles', 'departments']);
        }

        /**
         * @throws ValidationException
         */
        public static function delete(User $user): void
        {
            static::guardLastAdmin($user, null);

            $user->tokens()->delete();
            $user->delete();
        }

        /**
         * Customers link `client` users only; departments (queues) belong to staff only.
         *
         * @param array<string, mixed> $data
         *
         * @throws ValidationException
         */
        protected static function guardAssignments(string $role, array $data): void
        {
            $isClient = $role === UserRole::CLIENT->value;

            if (!$isClient && ($data['customer_id'] ?? null) !== null) {
                throw ValidationException::withMessages([
                    'customer_id' => ['Only users with the client role can be linked to a customer.'],
                ]);
            }

            if ($isClient && ($data['department_ids'] ?? []) !== []) {
                throw ValidationException::withMessages([
                    'department_ids' => ['Clients cannot be assigned to departments.'],
                ]);
            }
        }

        /**
         * @param array<string, mixed> $data
         */
        protected static function applyAssignments(User $user, array $data): void
        {
            if (array_key_exists('customer_id', $data)) {
                $user->customer_id = $data['customer_id'];
                $user->save();
            }

            if (array_key_exists('department_ids', $data)) {
                DepartmentService::syncDepartmentsOfUser($user, array_map('intval', $data['department_ids']));
            }
        }

        /**
         * Switching roles drops the assignments that are not valid for the new role.
         *
         * @param array<string, mixed> $data
         */
        protected static function resetAssignmentsForRole(User $user, string $role, array $data): void
        {
            if ($role === UserRole::CLIENT->value) {
                $user->departments()->detach();

                return;
            }

            if (array_key_exists('customer_id', $data)) {
                return;
            }

            $user->customer_id = null;
            $user->save();
        }

        /**
         * A tenant must always keep at least one admin.
         *
         * @throws ValidationException
         */
        protected static function guardLastAdmin(User $user, ?string $newRole): void
        {
            if (!$user->hasRole(UserRole::ADMIN->value)) {
                return;
            }

            if ($newRole === UserRole::ADMIN->value) {
                return;
            }

            if (User::query()->role(UserRole::ADMIN->value)->count() > 1) {
                return;
            }

            throw ValidationException::withMessages([
                'role' => ['The tenant must keep at least one admin.'],
            ]);
        }
    }
}
