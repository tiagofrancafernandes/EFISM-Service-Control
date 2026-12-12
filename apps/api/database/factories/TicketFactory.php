<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\TicketPriority;
use App\Enums\TicketStatus;
use App\Models\Customer;
use App\Models\Ticket;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * Builds tickets directly (bypassing protocol generation), so protocol and code are random unique values.
 *
 * @extends Factory<Ticket>
 */
class TicketFactory extends Factory
{
    protected $model = Ticket::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'protocol' => '2026-' . fake()->unique()->numerify('9#####'),
            'code' => 'TKT-' . fake()->unique()->numerify('9#####'),
            'public_token' => Str::random(40),
            'title' => fake()->sentence(4),
            'description' => fake()->paragraph(),
            'status' => TicketStatus::OPEN,
            'priority' => TicketPriority::MEDIUM,
            'customer_id' => Customer::factory(),
        ];
    }

    public function status(TicketStatus $status): static
    {
        return $this->state(fn (): array => ['status' => $status]);
    }

    public function priority(TicketPriority $priority): static
    {
        return $this->state(fn (): array => ['priority' => $priority]);
    }
}
