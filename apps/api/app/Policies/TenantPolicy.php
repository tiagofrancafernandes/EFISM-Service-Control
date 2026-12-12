<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\TenantPermission;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Shared helpers for tenant policies. Permission checks never throw for unknown permissions.
 */
abstract class TenantPolicy
{
    protected function allows(User $user, TenantPermission $permission): bool
    {
        return $user->checkPermissionTo($permission->value);
    }

    protected function owns(User $user, Model $model, string $attribute): bool
    {
        $ownerId = $model->getAttribute($attribute);

        if ($ownerId === null) {
            return false;
        }

        return (int) $ownerId === (int) $user->getKey();
    }

    /**
     * Department scoping: admins (who manage departments) see every department; any other staff member
     * only reaches records of the departments they are assigned to. Records without a department are
     * not scoped.
     */
    protected function inDepartmentScope(User $user, Model $model, string $attribute = 'department_id'): bool
    {
        if ($this->allows($user, TenantPermission::DEPARTMENTS_MANAGE)) {
            return true;
        }

        $departmentId = $model->getAttribute($attribute);

        if ($departmentId === null) {
            return true;
        }

        return $user->belongsToDepartment((int) $departmentId);
    }
}
