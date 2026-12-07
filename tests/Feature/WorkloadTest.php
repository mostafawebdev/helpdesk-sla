<?php

namespace Tests\Feature;

use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WorkloadTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_counts_open_breached_and_at_risk_tickets_per_agent(): void
    {
        $mariam = User::factory()->create(['name' => 'Mariam Haddad']);
        $youssef = User::factory()->create(['name' => 'Youssef Kamal']);

        Ticket::factory()->forAgent($mariam)->create([
            'subject' => 'Mariam on track',
            'first_response_due_at' => now()->addMinutes(200),
            'resolution_due_at' => now()->addMinutes(1000),
        ]);
        Ticket::factory()->forAgent($mariam)->breached()->create(['subject' => 'Mariam breached']);
        Ticket::factory()->forAgent($youssef)->create([
            'subject' => 'Youssef at risk',
            'first_response_due_at' => now()->addMinutes(10),
        ]);
        Ticket::factory()->create(['subject' => 'Nobody owns me']);

        $this->actingAs($mariam)
            ->get('/workload')
            ->assertOk()
            ->assertSee('Mariam Haddad')
            ->assertSee('Youssef Kamal')
            ->assertViewHas('total', 4)
            ->assertViewHas('unassigned', 1);

        $rows = $this->get('/workload')->viewData('rows');

        $mariamRow = $rows->firstWhere('agent.id', $mariam->id);

        $this->assertSame(2, $mariamRow['open']);
        $this->assertSame(1, $mariamRow['breached']);
        $this->assertSame(0, $mariamRow['at_risk']);
        $this->assertSame('Mariam breached', $mariamRow['next_due']->subject);
    }
}
