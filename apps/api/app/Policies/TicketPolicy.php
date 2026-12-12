<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\TenantPermission;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Agents and admins see every ticket of the tenant (department scoping arrives with departments, task 003-01).
 * Clients only see the tickets they requested.
 */
class TicketPolicy extends TenantPolicy
{
    public function viewAny(User $user): bool
    {
        return $this->allows($user, TenantPermission::TICKETS_VIEW_ANY)
            || $this->allows($user, TenantPermission::TICKETS_VIEW_OWN);
    }

    public function view(User $user, Model $ticket): bool
    {
        if ($this->allows($user, TenantPermission::TICKETS_VIEW_ANY)) {
            return true;
        }

        return $this->allows($user, TenantPermission::TICKETS_VIEW_OWN)
            && $this->owns($user, $ticket, 'requester_id');
    }

    public function create(User $user): bool
    {
        return $this->allows($user, TenantPermission::TICKETS_CREATE);
    }

    public function update(User $user, Model $ticket): bool
    {
        return $this->allows($user, TenantPermission::TICKETS_UPDATE);
    }

    public function assign(User $user, Model $ticket): bool
    {
        return $this->allows($user, TenantPermission::TICKETS_ASSIGN);
    }

    public function replyPublic(User $user, Model $ticket): bool
    {
        if (!$this->allows($user, TenantPermission::TICKETS_REPLY_PUBLIC)) {
            return false;
        }

        return $this->view($user, $ticket);
    }

    public function replyInternal(User $user, Model $ticket): bool
    {
        return $this->allows($user, TenantPermission::TICKETS_REPLY_INTERNAL);
    }

    public function convertToServiceOrder(User $user, Model $ticket): bool
    {
        return $this->allows($user, TenantPermission::TICKETS_CONVERT_TO_OS);
    }

    public function delete(User $user, Model $ticket): bool
    {
        return $this->allows($user, TenantPermission::TICKETS_DELETE);
    }
}
