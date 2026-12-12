<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Ticket;
use App\Services\Domain\SlaSettingsService;
use App\Services\Domain\SlaStateService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Ticket
 */
class TicketResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $sla = SlaStateService::evaluate($this->resource, SlaSettingsService::businessHours(), now()->utc());

        return [
            'id' => $this->id,
            'protocol' => $this->protocol,
            'code' => $this->code,
            'public_token' => $this->getAttributeValue('public_token'),
            'title' => $this->title,
            'description' => $this->description,
            'status' => $this->status->value,
            'allowed_transitions' => array_map(
                static fn ($status): string => $status->value,
                $this->status->allowedTransitions(),
            ),
            'priority' => $this->priority->value,
            'department_id' => $this->department_id,
            'category_id' => $this->category_id,
            'customer_id' => $this->customer_id,
            'requester_id' => $this->requester_id,
            'assignee_id' => $this->assignee_id,
            'department' => $this->whenLoaded('department', fn (): ?array => $this->summary($this->department)),
            'category' => $this->whenLoaded('category', fn (): ?array => $this->summary($this->category)),
            'customer' => $this->whenLoaded('customer', fn (): ?array => $this->summary($this->customer)),
            'requester' => $this->whenLoaded('requester', fn (): ?array => $this->summary($this->requester)),
            'assignee' => $this->whenLoaded('assignee', fn (): ?array => $this->summary($this->assignee)),
            'tags' => $this->whenLoaded('tags', fn (): array => $this->tags->pluck('name')->values()->all()),
            'sla_first_response_due_at' => $this->sla_first_response_due_at?->toIso8601String(),
            'sla_resolution_due_at' => $this->sla_resolution_due_at?->toIso8601String(),
            'sla_paused_at' => $this->sla_paused_at?->toIso8601String(),
            'sla_policy_id' => $this->sla_policy_id,
            'sla_state' => $sla->state->value,
            'sla_remaining_minutes' => $sla->resolutionRemainingMinutes,
            'sla_first_response_remaining_minutes' => $sla->firstResponseRemainingMinutes,
            'first_responded_at' => $this->first_responded_at?->toIso8601String(),
            'resolved_at' => $this->resolved_at?->toIso8601String(),
            'closed_at' => $this->closed_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }

    /**
     * @return array{id: mixed, name: mixed}|null
     */
    private function summary(mixed $related): ?array
    {
        if ($related === null) {
            return null;
        }

        return ['id' => $related->id, 'name' => $related->name];
    }
}
