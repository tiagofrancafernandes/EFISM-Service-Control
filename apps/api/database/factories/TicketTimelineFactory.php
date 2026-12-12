<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\TimelineEntryType;
use App\Models\Ticket;
use App\Models\TicketTimeline;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Builds raw entries (bypassing TicketTimelineService), mostly to craft fixtures in tests.
 *
 * @extends Factory<TicketTimeline>
 */
class TicketTimelineFactory extends Factory
{
    protected $model = TicketTimeline::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'ticket_id' => Ticket::factory(),
            'type' => TimelineEntryType::PUBLIC_REPLY,
            'is_internal' => false,
            'content' => fake()->sentence(),
            'metadata' => null,
            'author_id' => null,
        ];
    }

    public function type(TimelineEntryType $type): static
    {
        return $this->state(fn (): array => [
            'type' => $type,
            'is_internal' => $type->isInternal(),
        ]);
    }
}
