<?php

declare(strict_types=1);

namespace App\DTOs;

use App\Enums\SlaState;

/**
 * The SLA situation of a ticket at one instant. Remaining values are business minutes (negative when overdue)
 * and are null once the corresponding target stopped counting (answered / resolved).
 */
final class SlaSnapshot
{
    public function __construct(
        public readonly SlaState $state,
        public readonly ?int $firstResponseRemainingMinutes,
        public readonly ?int $resolutionRemainingMinutes,
    ) {
    }
}
