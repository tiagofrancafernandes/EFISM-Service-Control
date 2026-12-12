<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\TenantPermission;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class CategoryPolicy extends TenantPolicy
{
    public function viewAny(User $user): bool
    {
        return $this->allows($user, TenantPermission::CATEGORIES_VIEW_ANY);
    }

    public function view(User $user, Model $category): bool
    {
        return $this->allows($user, TenantPermission::CATEGORIES_VIEW_ANY);
    }

    public function create(User $user): bool
    {
        return $this->allows($user, TenantPermission::CATEGORIES_MANAGE);
    }

    public function update(User $user, Model $category): bool
    {
        return $this->allows($user, TenantPermission::CATEGORIES_MANAGE);
    }

    public function delete(User $user, Model $category): bool
    {
        return $this->allows($user, TenantPermission::CATEGORIES_MANAGE);
    }
}
