<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\TicketPriority;
use App\Http\Requests\SlaPolicyRequest;
use App\Http\Resources\SlaPolicyResource;
use App\Models\SlaPolicy;
use App\Services\Domain\SlaPolicyService;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

class SlaPolicyController extends Controller
{
    use AuthorizesRequests;

    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', SlaPolicy::class);

        $request->validate([
            'search' => ['sometimes', 'nullable', 'string', 'max:255'],
            'is_active' => ['sometimes', 'boolean'],
            'priority' => ['sometimes', Rule::enum(TicketPriority::class)],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:' . SlaPolicyService::MAX_PER_PAGE],
        ]);

        $policies = SlaPolicyService::paginate(
            [
                'search' => $request->input('search'),
                'is_active' => $request->has('is_active') ? $request->boolean('is_active') : null,
                'priority' => $request->input('priority'),
            ],
            (int) $request->input('per_page', SlaPolicyService::DEFAULT_PER_PAGE),
        );

        return SlaPolicyResource::collection($policies);
    }

    public function store(SlaPolicyRequest $request): JsonResponse
    {
        $this->authorize('create', SlaPolicy::class);

        $policy = SlaPolicyService::create($request->validated());

        return (new SlaPolicyResource($policy))->response()->setStatusCode(201);
    }

    public function show(SlaPolicy $slaPolicy): SlaPolicyResource
    {
        $this->authorize('view', $slaPolicy);

        return new SlaPolicyResource($slaPolicy);
    }

    public function update(SlaPolicyRequest $request, SlaPolicy $slaPolicy): SlaPolicyResource
    {
        $this->authorize('update', $slaPolicy);

        return new SlaPolicyResource(SlaPolicyService::update($slaPolicy, $request->validated()));
    }

    public function destroy(SlaPolicy $slaPolicy): JsonResponse
    {
        $this->authorize('delete', $slaPolicy);

        SlaPolicyService::delete($slaPolicy);

        return response()->json(['message' => 'SLA policy deleted.']);
    }

    public function setDefault(SlaPolicy $slaPolicy): SlaPolicyResource
    {
        $this->authorize('setDefault', $slaPolicy);

        return new SlaPolicyResource(SlaPolicyService::setDefault($slaPolicy));
    }
}
