<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\TenantPermission;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class SlaPolicyPolicy extends TenantPolicy
{
    public function viewAny(User $user): bool
    {
        return $this->allows($user, TenantPermission::SLA_VIEW);
    }

    public function view(User $user, Model $slaPolicy): bool
    {
        return $this->allows($user, TenantPermission::SLA_VIEW);
    }

    public function create(User $user): bool
    {
        return $this->allows($user, TenantPermission::SLA_MANAGE);
    }

    public function update(User $user, Model $slaPolicy): bool
    {
        return $this->allows($user, TenantPermission::SLA_MANAGE);
    }

    public function delete(User $user, Model $slaPolicy): bool
    {
        return $this->allows($user, TenantPermission::SLA_MANAGE);
    }
}
