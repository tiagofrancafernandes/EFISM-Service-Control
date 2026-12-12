<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Health of the SLA clock of one ticket.
 */
enum SlaState: string
{
    case NONE = 'none';
    case OK = 'ok';
    case WARNING = 'warning';
    case BREACHED = 'breached';
    case PAUSED = 'paused';
}
