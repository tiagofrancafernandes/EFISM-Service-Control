<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\ServiceOrderStatus;
use App\Models\ServiceOrder;
use App\Models\Ticket;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Builds service orders directly (bypassing the conversion service), so the code is a random unique value.
 *
 * @extends Factory<ServiceOrder>
 */
class ServiceOrderFactory extends Factory
{
    protected $model = ServiceOrder::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $ticket = Ticket::factory()->create();

        return [
            'code' => 'OS-' . fake()->unique()->numerify('9#####'),
            'protocol' => $ticket->protocol,
            'ticket_id' => $ticket->id,
            'customer_id' => $ticket->customer_id,
            'status' => ServiceOrderStatus::PENDING,
            'title' => $ticket->title,
            'description' => $ticket->description,
            'address' => fake()->address(),
        ];
    }

    public function status(ServiceOrderStatus $status): static
    {
        return $this->state(fn (): array => ['status' => $status]);
    }
}
