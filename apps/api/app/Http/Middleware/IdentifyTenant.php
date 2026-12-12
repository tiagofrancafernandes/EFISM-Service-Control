<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\Tenant;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Stancl\Tenancy\Database\Models\Domain;
use Symfony\Component\HttpFoundation\Response;

class IdentifyTenant
{
    public const TENANT_HEADER = 'X-Tenant-ID';

    protected const INITIALIZED_ATTRIBUTE = 'tenancy.initialized_by_middleware';

    /**
     * Identify the tenant by request host (registered domain) or by the X-Tenant-ID header
     * and initialize its schema. A tenancy context initialized beforehand (jobs, tests) is kept
     * when the request does not carry any tenant identifier.
     *
     * @param Closure(Request): Response $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $tenant = static::resolveTenant($request);

        if ($tenant === null && tenancy()->initialized) {
            return $next($request);
        }

        if ($tenant === null) {
            return new JsonResponse([
                'message' => 'Tenant could not be identified for this request.',
                'error' => 'TENANT_NOT_FOUND',
            ], 404);
        }

        tenancy()->initialize($tenant);
        $request->attributes->set(static::INITIALIZED_ATTRIBUTE, true);

        return $next($request);
    }

    /**
     * Leave the tenant schema once the response is sent, but only when this middleware entered it.
     */
    public function terminate(Request $request, Response $response): void
    {
        if ($request->attributes->get(static::INITIALIZED_ATTRIBUTE) !== true) {
            return;
        }

        tenancy()->end();
    }

    protected static function resolveTenant(Request $request): ?Tenant
    {
        $domain = Domain::query()
            ->where('domain', $request->getHost())
            ->first();

        if ($domain !== null) {
            return static::findTenant((string) $domain->tenant_id);
        }

        $tenantId = trim((string) $request->header(static::TENANT_HEADER, ''));

        if ($tenantId === '') {
            return null;
        }

        return static::findTenant($tenantId);
    }

    protected static function findTenant(string $tenantId): ?Tenant
    {
        $tenant = Tenant::query()->find($tenantId);

        if (!$tenant instanceof Tenant) {
            return null;
        }

        return $tenant;
    }
}
