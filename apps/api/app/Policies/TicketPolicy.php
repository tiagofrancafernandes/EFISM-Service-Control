<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\TenantPermission;
use App\Models\Ticket;
use App\Models\User;

/**
 * Admins see every ticket of the tenant; agents only the tickets of their departments (tickets without a
 * department are visible to all agents). Clients only see the tickets they requested.
 */
class TicketPolicy extends TenantPolicy
{
    public function viewAny(User $user): bool
    {
        return $this->allows($user, TenantPermission::TICKETS_VIEW_ANY)
            || $this->allows($user, TenantPermission::TICKETS_VIEW_OWN);
    }

    public function view(User $user, Ticket $ticket): bool
    {
        if ($this->allows($user, TenantPermission::TICKETS_VIEW_ANY)) {
            return $this->inDepartmentScope($user, $ticket);
        }

        return $this->allows($user, TenantPermission::TICKETS_VIEW_OWN)
            && $this->owns($user, $ticket, 'requester_id');
    }

    public function create(User $user): bool
    {
        return $this->allows($user, TenantPermission::TICKETS_CREATE);
    }

    public function update(User $user, Ticket $ticket): bool
    {
        if (!$this->allows($user, TenantPermission::TICKETS_UPDATE)) {
            return false;
        }

        return $this->inDepartmentScope($user, $ticket);
    }

    public function assign(User $user, Ticket $ticket): bool
    {
        if (!$this->allows($user, TenantPermission::TICKETS_ASSIGN)) {
            return false;
        }

        return $this->inDepartmentScope($user, $ticket);
    }

    public function replyPublic(User $user, Ticket $ticket): bool
    {
        if (!$this->allows($user, TenantPermission::TICKETS_REPLY_PUBLIC)) {
            return false;
        }

        return $this->view($user, $ticket);
    }

    public function replyInternal(User $user, Ticket $ticket): bool
    {
        if (!$this->allows($user, TenantPermission::TICKETS_REPLY_INTERNAL)) {
            return false;
        }

        return $this->inDepartmentScope($user, $ticket);
    }

    /**
     * Staff-only registry of the services (atendimentos) performed on the ticket.
     */
    public function viewServiceRecords(User $user, Ticket $ticket): bool
    {
        if (!$this->allows($user, TenantPermission::SERVICE_RECORDS_VIEW)) {
            return false;
        }

        return $this->view($user, $ticket);
    }

    public function createServiceRecord(User $user, Ticket $ticket): bool
    {
        if (!$this->allows($user, TenantPermission::SERVICE_RECORDS_CREATE)) {
            return false;
        }

        return $this->view($user, $ticket);
    }

    public function convertToServiceOrder(User $user, Ticket $ticket): bool
    {
        if (!$this->allows($user, TenantPermission::TICKETS_CONVERT_TO_OS)) {
            return false;
        }

        return $this->inDepartmentScope($user, $ticket);
    }

    public function delete(User $user, Ticket $ticket): bool
    {
        return $this->allows($user, TenantPermission::TICKETS_DELETE);
    }
}
