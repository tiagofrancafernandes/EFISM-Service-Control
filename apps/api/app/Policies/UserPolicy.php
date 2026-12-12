<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\TenantPermission;
use App\Models\User;

class UserPolicy extends TenantPolicy
{
    public function viewAny(User $user): bool
    {
        return $this->allows($user, TenantPermission::USERS_MANAGE);
    }

    public function view(User $user, User $target): bool
    {
        return $this->allows($user, TenantPermission::USERS_MANAGE);
    }

    public function create(User $user): bool
    {
        return $this->allows($user, TenantPermission::USERS_MANAGE);
    }

    public function update(User $user, User $target): bool
    {
        return $this->allows($user, TenantPermission::USERS_MANAGE);
    }

    public function delete(User $user, User $target): bool
    {
        if ($user->is($target)) {
            return false;
        }

        return $this->allows($user, TenantPermission::USERS_MANAGE);
    }
}
