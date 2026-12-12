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
}
