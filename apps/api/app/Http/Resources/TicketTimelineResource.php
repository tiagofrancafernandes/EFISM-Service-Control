<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\TicketTimeline;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Entries are filtered by TicketTimelineService before reaching this resource; the resource itself never
 * serialises an internal entry for a user that cannot see them (defence in depth).
 *
 * @mixin TicketTimeline
 */
class TicketTimelineResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'ticket_id' => $this->ticket_id,
            'type' => $this->type->value,
            'is_internal' => $this->is_internal,
            'content' => $this->content,
            'metadata' => $this->metadata,
            'author' => $this->whenLoaded('author', fn (): ?array => $this->author === null ? null : [
                'id' => $this->author->id,
                'name' => $this->author->name,
            ]),
            'attachments' => $this->whenLoaded('attachments', fn (): array => $this->attachments
                ->map(static fn ($attachment): array => [
                    'id' => $attachment->id,
                    'original_name' => $attachment->original_name,
                    'mime_type' => $attachment->mime_type,
                    'size' => $attachment->size,
                ])
                ->values()
                ->all()),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
