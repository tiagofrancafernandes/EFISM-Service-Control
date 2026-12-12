<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\TenantPermission;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class CustomerPolicy extends TenantPolicy
{
    public function viewAny(User $user): bool
    {
        return $this->allows($user, TenantPermission::CUSTOMERS_VIEW_ANY);
    }

    public function view(User $user, Model $customer): bool
    {
        return $this->allows($user, TenantPermission::CUSTOMERS_VIEW_ANY);
    }

    public function create(User $user): bool
    {
        return $this->allows($user, TenantPermission::CUSTOMERS_MANAGE);
    }

    public function update(User $user, Model $customer): bool
    {
        return $this->allows($user, TenantPermission::CUSTOMERS_MANAGE);
    }

    public function delete(User $user, Model $customer): bool
    {
        return $this->allows($user, TenantPermission::CUSTOMERS_MANAGE);
    }
}
