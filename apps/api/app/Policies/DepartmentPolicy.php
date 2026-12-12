<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\TenantPermission;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class DepartmentPolicy extends TenantPolicy
{
    public function viewAny(User $user): bool
    {
        return $this->allows($user, TenantPermission::DEPARTMENTS_VIEW_ANY);
    }

    /**
     * Admins read any department; agents and technicians only the departments they belong to.
     */
    public function view(User $user, Model $department): bool
    {
        if (!$this->allows($user, TenantPermission::DEPARTMENTS_VIEW_ANY)) {
            return false;
        }

        if ($this->allows($user, TenantPermission::DEPARTMENTS_MANAGE)) {
            return true;
        }

        $departmentId = $department->getKey();

        if ($departmentId === null) {
            return false;
        }

        return $user->belongsToDepartment((int) $departmentId);
    }

    public function create(User $user): bool
    {
        return $this->allows($user, TenantPermission::DEPARTMENTS_MANAGE);
    }

    public function update(User $user, Model $department): bool
    {
        return $this->allows($user, TenantPermission::DEPARTMENTS_MANAGE);
    }

    public function delete(User $user, Model $department): bool
    {
        return $this->allows($user, TenantPermission::DEPARTMENTS_MANAGE);
    }
}
