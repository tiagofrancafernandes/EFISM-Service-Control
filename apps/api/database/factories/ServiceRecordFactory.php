<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\ServiceChannel;
use App\Models\ServiceRecord;
use App\Models\Ticket;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ServiceRecord>
 */
class ServiceRecordFactory extends Factory
{
    protected $model = ServiceRecord::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'ticket_id' => Ticket::factory(),
            'channel' => ServiceChannel::PHONE,
            'minutes_spent' => fake()->numberBetween(5, 90),
            'summary' => fake()->sentence(),
            'author_id' => null,
        ];
    }
}
