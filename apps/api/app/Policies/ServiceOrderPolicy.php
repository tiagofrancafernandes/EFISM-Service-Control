<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\TenantPermission;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Technicians only see and execute the orders assigned to them; clients only see their own.
 */
class ServiceOrderPolicy extends TenantPolicy
{
    public function viewAny(User $user): bool
    {
        return $this->allows($user, TenantPermission::SERVICE_ORDERS_VIEW_ANY)
            || $this->allows($user, TenantPermission::SERVICE_ORDERS_VIEW_ASSIGNED)
            || $this->allows($user, TenantPermission::SERVICE_ORDERS_VIEW_OWN);
    }

    public function view(User $user, Model $serviceOrder): bool
    {
        if ($this->allows($user, TenantPermission::SERVICE_ORDERS_VIEW_ANY)) {
            return true;
        }

        if ($this->allows($user, TenantPermission::SERVICE_ORDERS_VIEW_ASSIGNED)
            && $this->owns($user, $serviceOrder, 'technician_id')) {
            return true;
        }

        return $this->allows($user, TenantPermission::SERVICE_ORDERS_VIEW_OWN)
            && $this->owns($user, $serviceOrder, 'requester_id');
    }

    public function create(User $user): bool
    {
        return $this->allows($user, TenantPermission::SERVICE_ORDERS_CREATE);
    }

    public function assign(User $user, Model $serviceOrder): bool
    {
        return $this->allows($user, TenantPermission::SERVICE_ORDERS_ASSIGN);
    }

    public function execute(User $user, Model $serviceOrder): bool
    {
        return $this->allows($user, TenantPermission::SERVICE_ORDERS_EXECUTE)
            && $this->owns($user, $serviceOrder, 'technician_id');
    }

    public function cancel(User $user, Model $serviceOrder): bool
    {
        return $this->allows($user, TenantPermission::SERVICE_ORDERS_CANCEL);
    }
}
