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
         * @param array{name: string, email: string, password: string, role: string} $data
         */
        public static function create(array $data): User
        {
            $user = User::query()->create([
                'name' => $data['name'],
                'email' => $data['email'],
                'password' => $data['password'],
                'email_verified_at' => now(),
            ]);

            $user->syncRoles([$data['role']]);

            return $user->load('roles');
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

            $user->fill(array_intersect_key($data, array_flip(['name', 'email', 'password'])));
            $user->save();

            if (array_key_exists('role', $data)) {
                $user->syncRoles([(string) $data['role']]);
            }

            return $user->load('roles');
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
