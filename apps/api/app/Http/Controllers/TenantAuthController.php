<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\TenantLoginRequest;
use App\Models\User;
use App\Services\Domain\TenantAuthService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TenantAuthController extends Controller
{
    public function login(TenantLoginRequest $request): JsonResponse
    {
        $payload = TenantAuthService::login(
            (string) $request->input('email'),
            (string) $request->input('password'),
            (string) $request->input('device_name', 'web'),
        );

        return response()->json($payload);
    }

    public function me(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return response()->json([
            'tenant' => TenantAuthService::formatTenant(),
            'user' => TenantAuthService::formatUser($user),
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $user->currentAccessToken()->delete();

        return response()->json(['message' => 'Logged out.']);
    }
}
