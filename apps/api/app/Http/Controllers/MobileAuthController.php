<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Services\MobileAuthService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MobileAuthController extends Controller
{
    public function login(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'tenant_identifier' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
            'device_name' => ['nullable', 'string', 'max:100'],
        ]);

        $payload = MobileAuthService::login(
            (string) $validated['tenant_identifier'],
            (string) $validated['email'],
            (string) $validated['password'],
            (string) ($validated['device_name'] ?? 'mobile-app')
        );

        return response()->json($payload);
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json([
            'user' => MobileAuthService::formatUserWithPermissions($request->user()),
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()?->delete();

        return response()->json(['message' => 'Logged out successfully.']);
    }
}
