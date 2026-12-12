<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\TenantPermission;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class TagPolicy extends TenantPolicy
{
    public function viewAny(User $user): bool
    {
        return $this->allows($user, TenantPermission::TAGS_VIEW_ANY);
    }

    public function view(User $user, Model $tag): bool
    {
        return $this->allows($user, TenantPermission::TAGS_VIEW_ANY);
    }

    public function create(User $user): bool
    {
        return $this->allows($user, TenantPermission::TAGS_CREATE);
    }

    public function delete(User $user, Model $tag): bool
    {
        return $this->allows($user, TenantPermission::TAGS_MANAGE);
    }
}
