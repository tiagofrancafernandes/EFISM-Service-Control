<?php

declare(strict_types=1);

namespace Tests\Concerns;

use App\Enums\UserRole;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Testing\TestResponse;

/**
 * Helpers to issue authenticated requests against /api/tenant/* in feature tests.
 * Requires InteractsWithTenantSchemas and a `$tenant` property.
 */
trait MakesTenantApiRequests
{
    protected function userFor(UserRole $role, ?Tenant $tenant = null): User
    {
        $tenant ??= $this->tenant;

        return $tenant->run(static function () use ($role): User {
            $user = User::factory()->create(['email' => $role->value . '-' . bin2hex(random_bytes(3)) . '@acme.test']);
            $user->assignRole($role->value);

            return $user;
        });
    }

    protected function tokenFor(UserRole $role, ?Tenant $tenant = null): string
    {
        $tenant ??= $this->tenant;
        $user = $this->userFor($role, $tenant);

        return $tenant->run(static fn (): string => $user->createToken('test')->plainTextToken);
    }

    protected function tokenOf(User $user, ?Tenant $tenant = null): string
    {
        $tenant ??= $this->tenant;

        return $tenant->run(static fn (): string => $user->createToken('test')->plainTextToken);
    }

    /**
     * @param array<string, mixed> $data
     */
    protected function api(string $method, string $uri, ?string $token, array $data = [], ?Tenant $tenant = null): TestResponse
    {
        $tenant ??= $this->tenant;

        // The application instance is shared by the requests of one test: drop the cached authenticated user.
        $this->app['auth']->forgetGuards();

        $headers = ['X-Tenant-ID' => (string) $tenant->getTenantKey()];

        if ($token !== null) {
            $headers['Authorization'] = 'Bearer ' . $token;
        }

        return $this->withHeaders($headers)->json($method, '/api/tenant/' . $uri, $data);
    }
}
