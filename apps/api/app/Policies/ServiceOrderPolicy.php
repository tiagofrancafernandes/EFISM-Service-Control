<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\TenantPermission;
use App\Models\ServiceOrder;
use App\Models\User;

/**
 * Admins see every order; agents the orders of their departments (orders without department are visible to
 * all agents). Technicians only see and execute the orders assigned to them; clients only see their own.
 */
class ServiceOrderPolicy extends TenantPolicy
{
    public function viewAny(User $user): bool
    {
        return $this->allows($user, TenantPermission::SERVICE_ORDERS_VIEW_ANY)
            || $this->allows($user, TenantPermission::SERVICE_ORDERS_VIEW_ASSIGNED)
            || $this->allows($user, TenantPermission::SERVICE_ORDERS_VIEW_OWN);
    }

    public function view(User $user, ServiceOrder $serviceOrder): bool
    {
        if ($this->allows($user, TenantPermission::SERVICE_ORDERS_VIEW_ANY)) {
            return $this->inDepartmentScope($user, $serviceOrder);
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

    public function assign(User $user, ServiceOrder $serviceOrder): bool
    {
        if (!$this->allows($user, TenantPermission::SERVICE_ORDERS_ASSIGN)) {
            return false;
        }

        return $this->inDepartmentScope($user, $serviceOrder);
    }

    public function execute(User $user, ServiceOrder $serviceOrder): bool
    {
        return $this->allows($user, TenantPermission::SERVICE_ORDERS_EXECUTE)
            && $this->owns($user, $serviceOrder, 'technician_id');
    }

    public function cancel(User $user, ServiceOrder $serviceOrder): bool
    {
        if (!$this->allows($user, TenantPermission::SERVICE_ORDERS_CANCEL)) {
            return false;
        }

        return $this->inDepartmentScope($user, $serviceOrder);
    }
}
