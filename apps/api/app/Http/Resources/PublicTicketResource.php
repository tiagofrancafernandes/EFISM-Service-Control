<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Ticket;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Non-sensitive view of a ticket for the unauthenticated requester: no description, people, customer or SLA data.
 *
 * @mixin Ticket
 */
class PublicTicketResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'protocol' => $this->protocol,
            'code' => $this->code,
            'title' => $this->title,
            'status' => $this->status->value,
            'priority' => $this->priority->value,
            'category' => $this->category?->name,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
            'resolved_at' => $this->resolved_at?->toIso8601String(),
            'closed_at' => $this->closed_at?->toIso8601String(),
        ];
    }
}
