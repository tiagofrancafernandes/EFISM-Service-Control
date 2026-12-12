<?php

declare(strict_types=1);

namespace App\Services\Domain;

use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

if (!class_exists(TenantAuthService::class)) {
    final class TenantAuthService
    {
        /**
         * Authenticate a user of the current tenant schema and issue a Sanctum token.
         * Must run with tenancy already initialized.
         *
         * @return array<string, mixed>
         *
         * @throws ValidationException
         */
        public static function login(string $email, string $password, string $deviceName): array
        {
            $user = User::query()->where('email', $email)->first();

            if (!$user instanceof User || !Hash::check($password, (string) $user->password)) {
                throw ValidationException::withMessages([
                    'email' => ['The provided credentials are incorrect.'],
                ]);
            }

            return [
                'token' => $user->createToken($deviceName)->plainTextToken,
                'token_type' => 'Bearer',
                'tenant' => static::formatTenant(),
                'user' => static::formatUser($user),
            ];
        }

        /**
         * @return array<string, mixed>
         */
        public static function formatUser(User $user): array
        {
            return [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'customer_id' => $user->customer_id,
                'department_ids' => $user->departments()->pluck('departments.id')->values()->all(),
                'roles' => $user->getRoleNames()->values()->all(),
                'permissions' => $user->getAllPermissions()->pluck('name')->values()->all(),
            ];
        }

        /**
         * @return array<string, mixed>
         */
        public static function formatTenant(): array
        {
            $tenant = tenant();

            return [
                'id' => $tenant?->getTenantKey(),
                'name' => $tenant?->name,
                'status' => $tenant?->status,
            ];
        }
    }
}
