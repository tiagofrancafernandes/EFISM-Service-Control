<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\TenantPermission;
use App\Models\SlaPolicy;
use App\Models\User;

class SlaPolicyPolicy extends TenantPolicy
{
    public function viewAny(User $user): bool
    {
        return $this->allows($user, TenantPermission::SLA_VIEW);
    }

    public function view(User $user, SlaPolicy $slaPolicy): bool
    {
        return $this->allows($user, TenantPermission::SLA_VIEW);
    }

    public function create(User $user): bool
    {
        return $this->allows($user, TenantPermission::SLA_MANAGE);
    }

    public function update(User $user, SlaPolicy $slaPolicy): bool
    {
        return $this->allows($user, TenantPermission::SLA_MANAGE);
    }

    public function delete(User $user, SlaPolicy $slaPolicy): bool
    {
        return $this->allows($user, TenantPermission::SLA_MANAGE);
    }

    public function setDefault(User $user, SlaPolicy $slaPolicy): bool
    {
        return $this->allows($user, TenantPermission::SLA_MANAGE);
    }

    public function viewTemplates(User $user): bool
    {
        return $this->allows($user, TenantPermission::SLA_VIEW);
    }

    public function importTemplates(User $user): bool
    {
        return $this->allows($user, TenantPermission::SLA_MANAGE);
    }

    public function viewBusinessHours(User $user): bool
    {
        return $this->allows($user, TenantPermission::SLA_VIEW);
    }

    public function updateBusinessHours(User $user): bool
    {
        return $this->allows($user, TenantPermission::SLA_MANAGE);
    }
}
