<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Tenant;
use App\Models\User;
use App\Services\Domain\TenantAuthService;
use Illuminate\Validation\ValidationException;

if (!class_exists(MobileAuthService::class)) {
    final class MobileAuthService
    {
        /**
         * Resolve tenant by ID or domain, enter its schema and authenticate the user there,
         * returning token and permissions. Later calls must send the X-Tenant-ID header.
         *
         * @return array<string, mixed>
         *
         * @throws ValidationException
         */
        public static function login(string $tenantIdentifier, string $email, string $password, string $deviceName = 'mobile-app'): array
        {
            $tenant = static::resolveTenant($tenantIdentifier);

            if ($tenant === null) {
                throw ValidationException::withMessages([
                    'tenant_identifier' => ['Tenant not found for the given ID or domain.'],
                ]);
            }

            tenancy()->initialize($tenant);

            try {
                return TenantAuthService::login($email, $password, $deviceName);
            } finally {
                tenancy()->end();
            }
        }

        /**
         * Format user payload with roles and permissions.
         *
         * @return array<string, mixed>
         */
        public static function formatUserWithPermissions(User $user): array
        {
            return TenantAuthService::formatUser($user);
        }

        private static function resolveTenant(string $identifier): ?Tenant
        {
            $normalized = trim($identifier);

            if ($normalized === '') {
                return null;
            }

            $byId = Tenant::query()->where('id', $normalized)->first();

            if ($byId !== null) {
                return $byId;
            }

            return Tenant::query()
                ->whereHas('domains', fn ($query) => $query->where('domain', $normalized))
                ->first();
        }
    }
}
