<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\TenantPermission;
use App\Http\Requests\DepartmentMembersRequest;
use App\Http\Requests\DepartmentRequest;
use App\Http\Resources\DepartmentResource;
use App\Models\Department;
use App\Models\User;
use App\Services\Domain\DepartmentService;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class DepartmentController extends Controller
{
    use AuthorizesRequests;

    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', Department::class);

        $request->validate([
            'search' => ['sometimes', 'nullable', 'string', 'max:255'],
            'is_active' => ['sometimes', 'boolean'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:' . DepartmentService::MAX_PER_PAGE],
        ]);

        /** @var User $user */
        $user = $request->user();

        // Only admins see every department; agents and technicians see the ones they belong to.
        $memberOf = $user->checkPermissionTo(TenantPermission::DEPARTMENTS_MANAGE->value) ? null : $user;

        $departments = DepartmentService::paginate(
            [
                'search' => $request->input('search'),
                'is_active' => $request->has('is_active') ? $request->boolean('is_active') : null,
            ],
            $memberOf,
            (int) $request->input('per_page', DepartmentService::DEFAULT_PER_PAGE),
        );

        return DepartmentResource::collection($departments);
    }

    public function store(DepartmentRequest $request): JsonResponse
    {
        $this->authorize('create', Department::class);

        $department = DepartmentService::create($request->validated());

        return (new DepartmentResource($department))->response()->setStatusCode(201);
    }

    public function show(Department $department): DepartmentResource
    {
        $this->authorize('view', $department);

        return new DepartmentResource($department->load('users'));
    }

    public function update(DepartmentRequest $request, Department $department): DepartmentResource
    {
        $this->authorize('update', $department);

        return new DepartmentResource(DepartmentService::update($department, $request->validated()));
    }

    public function destroy(Department $department): JsonResponse
    {
        $this->authorize('delete', $department);

        DepartmentService::delete($department);

        return response()->json(['message' => 'Department deleted.']);
    }

    public function syncUsers(DepartmentMembersRequest $request, Department $department): DepartmentResource
    {
        $this->authorize('update', $department);

        /** @var list<int> $userIds */
        $userIds = array_map('intval', (array) $request->input('user_ids'));

        return new DepartmentResource(DepartmentService::syncUsers($department, $userIds));
    }
}
