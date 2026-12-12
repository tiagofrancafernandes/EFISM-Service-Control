<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\SlaTemplateImportRequest;
use App\Http\Resources\SlaPolicyResource;
use App\Models\SlaPolicy;
use App\Services\Domain\SlaPolicyService;
use App\Services\Domain\SlaSettingsService;
use App\Services\Domain\SlaTemplateCatalog;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;

class SlaTemplateController extends Controller
{
    use AuthorizesRequests;

    /**
     * Catalog with the targets already converted to the business day of the tenant.
     */
    public function index(): JsonResponse
    {
        $this->authorize('viewTemplates', SlaPolicy::class);

        return response()->json([
            'data' => SlaTemplateCatalog::all(SlaSettingsService::businessHours()),
        ]);
    }

    public function import(SlaTemplateImportRequest $request): JsonResponse
    {
        $this->authorize('importTemplates', SlaPolicy::class);

        /** @var list<array<string, mixed>> $templates */
        $templates = array_values((array) $request->validated('templates'));

        $policies = SlaPolicyService::importTemplates($templates);

        return SlaPolicyResource::collection($policies)->response()->setStatusCode(201);
    }
}
