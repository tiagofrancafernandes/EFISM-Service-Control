<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Enums\TimelineEntryType;
use App\Models\Ticket;
use App\Models\TicketTimeline;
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
            'timeline' => $this->whenLoaded('publicTimeline', fn (): array => $this->publicTimeline
                ->map(static fn (TicketTimeline $entry): array => static::entry($entry))
                ->values()
                ->all()),
        ];
    }

    /**
     * Only the public conversation: no author identity, no internal metadata.
     *
     * @return array<string, mixed>
     */
    private static function entry(TicketTimeline $entry): array
    {
        $metadata = (array) $entry->metadata;

        if ($entry->type === TimelineEntryType::STATUS_CHANGE) {
            return [
                'type' => $entry->type->value,
                'from' => $metadata['from'] ?? null,
                'to' => $metadata['to'] ?? null,
                'created_at' => $entry->created_at?->toIso8601String(),
            ];
        }

        return [
            'type' => $entry->type->value,
            'content' => $entry->content,
            'author_kind' => $metadata['author_kind'] ?? 'staff',
            'created_at' => $entry->created_at?->toIso8601String(),
        ];
    }
}
