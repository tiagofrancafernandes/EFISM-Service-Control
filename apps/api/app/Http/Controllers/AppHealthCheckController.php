<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class AppHealthCheckController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        return response()->json([
            'status' => 'ok',
            'app' => config('app.name'),
            'environment' => config('app.env'),
            'method' => $request->method(),
            'timestamp' => now()->toIso8601String(),
        ]);
    }

    public function ping(Request $request): JsonResponse
    {
        return response()->json([
            'pong' => true,
            'method' => $request->method(),
            'timestamp' => now()->toIso8601String(),
        ]);
    }
}
