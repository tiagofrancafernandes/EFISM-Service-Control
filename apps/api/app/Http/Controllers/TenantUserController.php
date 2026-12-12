<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\TenantUserRequest;
use App\Models\User;
use App\Services\Domain\TenantAuthService;
use App\Services\Domain\TenantUserService;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TenantUserController extends Controller
{
    use AuthorizesRequests;

    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', User::class);

        $role = $request->input('role');

        $users = TenantUserService::list(is_string($role) ? $role : null);

        return response()->json([
            'data' => $users->map(static fn (User $user): array => TenantAuthService::formatUser($user))->values(),
        ]);
    }

    public function store(TenantUserRequest $request): JsonResponse
    {
        $this->authorize('create', User::class);

        $user = TenantUserService::create(array_merge($request->validated(), [
            'name' => (string) $request->input('name'),
            'email' => (string) $request->input('email'),
            'password' => (string) $request->input('password'),
            'role' => (string) $request->input('role'),
        ]));

        return response()->json(['data' => TenantAuthService::formatUser($user)], 201);
    }

    public function show(User $user): JsonResponse
    {
        $this->authorize('view', $user);

        return response()->json(['data' => TenantAuthService::formatUser($user)]);
    }

    public function update(TenantUserRequest $request, User $user): JsonResponse
    {
        $this->authorize('update', $user);

        $updated = TenantUserService::update($user, $request->validated());

        return response()->json(['data' => TenantAuthService::formatUser($updated)]);
    }

    public function destroy(User $user): JsonResponse
    {
        $this->authorize('delete', $user);

        TenantUserService::delete($user);

        return response()->json(['message' => 'User deleted.']);
    }
}
