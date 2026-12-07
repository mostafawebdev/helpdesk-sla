<?php

namespace Database\Factories;

use App\Models\Ticket;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Ticket> */
class TicketFactory extends Factory
{
    protected $model = Ticket::class;

    public function definition(): array
    {
        $openedAt = now()->subMinutes($this->faker->numberBetween(5, 600));

        return [
            'subject' => rtrim($this->faker->sentence(6), '.'),
            'body' => $this->faker->paragraph(),
            'requester_name' => $this->faker->name(),
            'requester_email' => $this->faker->safeEmail(),
            'status' => 'open',
            'priority' => 'normal',
            'assignee_id' => null,
            'first_response_minutes' => 240,
            'resolution_minutes' => 1440,
            'first_response_due_at' => $openedAt->copy()->addMinutes(240),
            'resolution_due_at' => $openedAt->copy()->addMinutes(1440),
            'first_responded_at' => null,
            'resolved_at' => null,
            'created_at' => $openedAt,
            'updated_at' => $openedAt,
        ];
    }

    public function forAgent(?User $agent = null): static
    {
        return $this->state(fn () => ['assignee_id' => $agent?->id ?? User::factory()]);
    }

    public function urgent(): static
    {
        return $this->state(fn (array $attributes) => [
            'priority' => 'urgent',
            'first_response_minutes' => 15,
            'resolution_minutes' => 240,
            'first_response_due_at' => $attributes['created_at']->copy()->addMinutes(15),
            'resolution_due_at' => $attributes['created_at']->copy()->addMinutes(240),
        ]);
    }

    public function breached(): static
    {
        return $this->state(fn (array $attributes) => [
            'created_at' => now()->subHours(6),
            'updated_at' => now()->subHours(6),
            'first_response_due_at' => now()->subHours(2),
            'resolution_due_at' => now()->subHour(),
        ]);
    }
}
