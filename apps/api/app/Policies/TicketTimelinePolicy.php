<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\TenantPermission;
use App\Models\Ticket;
use App\Models\TicketTimeline;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

/**
 * Timeline entries (and the files sent with them) are visible with the ticket; internal entries only to staff.
 * There is intentionally no update or delete ability: entries are immutable.
 */
class TicketTimelinePolicy extends TenantPolicy
{
    public function view(User $user, TicketTimeline $entry): bool
    {
        if ($entry->is_internal && !$this->allows($user, TenantPermission::TICKETS_VIEW_ANY)) {
            return false;
        }

        $ticket = $entry->ticket;

        if (!$ticket instanceof Ticket) {
            return false;
        }

        return Gate::forUser($user)->allows('view', $ticket);
    }
}
