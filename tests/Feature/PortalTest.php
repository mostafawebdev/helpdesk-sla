<?php

namespace Tests\Feature;

use App\Enums\TicketStatus;
use App\Models\Reply;
use App\Models\Ticket;
use App\Models\TicketPause;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class PortalTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_customer_can_read_their_ticket_without_signing_in(): void
    {
        $ticket = Ticket::factory()->create(['subject' => 'Cannot download statements']);

        $this->get('/t/'.$ticket->reference)
            ->assertOk()
            ->assertSee('Cannot download statements')
            ->assertSee($ticket->reference);
    }

    public function test_an_unknown_reference_is_a_404(): void
    {
        $this->get('/t/HD-9999')->assertNotFound();
    }

    public function test_a_customer_reply_is_recorded_and_starts_the_clock_again(): void
    {
        $this->travelTo(Carbon::parse('2026-12-07 09:00:00'));

        $ticket = Ticket::factory()->create([
            'status' => TicketStatus::PendingCustomer,
            'first_response_due_at' => now()->addMinutes(240),
            'resolution_due_at' => now()->addMinutes(1440),
        ]);

        $ticket->pauses()->create([
            'reason' => TicketPause::WAITING_ON_CUSTOMER,
            'paused_at' => now(),
        ]);

        $this->travel(45)->minutes();

        $this->post('/t/'.$ticket->reference, ['body' => 'The order number is 88213.'])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $ticket->refresh();

        $this->assertSame(TicketStatus::Open, $ticket->status);
        $this->assertFalse($ticket->isPaused());
        $this->assertSame('2026-12-07 13:45', $ticket->first_response_due_at->format('Y-m-d H:i'));
        $this->assertSame(1, $ticket->replies()->where('author_type', Reply::CUSTOMER)->count());
    }

    public function test_an_empty_reply_is_refused(): void
    {
        $ticket = Ticket::factory()->create();

        $this->post('/t/'.$ticket->reference, ['body' => ''])
            ->assertSessionHasErrors('body');

        $this->assertSame(0, $ticket->replies()->count());
    }

    public function test_the_portal_hides_internal_notes(): void
    {
        $ticket = Ticket::factory()->create();
        $ticket->replies()->create([
            'author_type' => Reply::AGENT,
            'author_name' => 'Mariam Haddad',
            'body' => 'Customer-facing answer.',
        ]);
        $ticket->replies()->create([
            'author_type' => Reply::CUSTOMER,
            'author_name' => $ticket->requester_name,
            'body' => 'Customer wrote this.',
        ]);

        $this->get('/t/'.$ticket->reference)
            ->assertOk()
            ->assertSee('Customer-facing answer.')
            ->assertDontSee('Customer wrote this.');
    }
}
