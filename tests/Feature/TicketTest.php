<?php

namespace Tests\Feature;

use App\Enums\Priority;
use App\Enums\TicketStatus;
use App\Models\CannedReply;
use App\Models\Reply;
use App\Models\SlaPolicy;
use App\Models\Ticket;
use App\Models\TicketPause;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class TicketTest extends TestCase
{
    use RefreshDatabase;

    private User $agent;

    protected function setUp(): void
    {
        parent::setUp();

        $this->agent = User::factory()->create(['name' => 'Mariam Haddad', 'email' => 'mariam@beacondesk.example']);

        SlaPolicy::create(['priority' => 'low', 'first_response_minutes' => 480, 'resolution_minutes' => 2880]);
        SlaPolicy::create(['priority' => 'normal', 'first_response_minutes' => 240, 'resolution_minutes' => 1440]);
        SlaPolicy::create(['priority' => 'high', 'first_response_minutes' => 60, 'resolution_minutes' => 480]);
        SlaPolicy::create(['priority' => 'urgent', 'first_response_minutes' => 15, 'resolution_minutes' => 240]);
    }

    public function test_guests_are_sent_to_the_login_page(): void
    {
        $this->get('/')->assertRedirect('/login');
        $this->get('/workload')->assertRedirect('/login');
        $this->get('/canned-replies')->assertRedirect('/login');
    }

    public function test_an_agent_can_sign_in(): void
    {
        $this->post('/login', ['email' => $this->agent->email, 'password' => 'password'])
            ->assertRedirect('/');

        $this->assertAuthenticatedAs($this->agent);
    }

    public function test_opening_a_ticket_copies_the_policy_and_mints_a_reference(): void
    {
        $this->travelTo(Carbon::parse('2026-12-07 09:00:00'));

        $response = $this->actingAs($this->agent)->post('/tickets', [
            'subject' => 'Checkout returns a 500 on the shipping step',
            'body' => 'It fails when I pick a carrier.',
            'requester_name' => 'Salma Adel',
            'requester_email' => 'salma@customer.example',
            'priority' => 'urgent',
            'assignee_id' => $this->agent->id,
        ]);

        $ticket = Ticket::sole();

        $response->assertRedirect(route('tickets.show', $ticket));

        $this->assertSame('HD-1001', $ticket->reference);
        $this->assertSame(15, $ticket->first_response_minutes);
        $this->assertSame('2026-12-07 09:15', $ticket->first_response_due_at->format('Y-m-d H:i'));
        $this->assertSame('2026-12-07 13:00', $ticket->resolution_due_at->format('Y-m-d H:i'));
        $this->assertSame(TicketStatus::Open, $ticket->status);
        $this->assertSame($this->agent->id, $ticket->assignee_id);
    }

    public function test_editing_a_policy_does_not_move_a_running_ticket(): void
    {
        $this->travelTo(Carbon::parse('2026-12-07 09:00:00'));

        $this->actingAs($this->agent)->post('/tickets', [
            'subject' => 'Invoice shows the old VAT rate',
            'body' => 'Body',
            'requester_name' => 'Omar Fathy',
            'requester_email' => 'omar@customer.example',
            'priority' => 'normal',
        ]);

        SlaPolicy::where('priority', 'normal')->update(['first_response_minutes' => 5]);

        $this->assertSame(240, Ticket::sole()->first_response_minutes);
    }

    public function test_it_refuses_a_ticket_without_a_requester(): void
    {
        $this->actingAs($this->agent)
            ->post('/tickets', [
                'subject' => 'Something',
                'body' => 'Body',
                'requester_name' => '',
                'requester_email' => 'not-an-email',
                'priority' => 'normal',
            ])
            ->assertSessionHasErrors(['requester_name', 'requester_email']);

        $this->assertSame(0, Ticket::count());
    }

    public function test_the_list_shows_live_tickets_by_default_and_can_be_filtered(): void
    {
        $open = Ticket::factory()->create(['subject' => 'Open ticket subject']);
        $resolved = Ticket::factory()->create([
            'subject' => 'Resolved ticket subject',
            'status' => TicketStatus::Resolved,
            'resolved_at' => now(),
        ]);

        $this->actingAs($this->agent)
            ->get('/')
            ->assertOk()
            ->assertSee('Open ticket subject')
            ->assertDontSee('Resolved ticket subject');

        $this->actingAs($this->agent)
            ->get('/?status=resolved')
            ->assertOk()
            ->assertSee('Resolved ticket subject')
            ->assertDontSee('Open ticket subject');
    }

    public function test_the_list_can_be_filtered_by_agent_and_priority(): void
    {
        $other = User::factory()->create(['name' => 'Youssef Kamal']);

        Ticket::factory()->forAgent($this->agent)->create(['subject' => 'Mine high', 'priority' => 'high']);
        Ticket::factory()->forAgent($other)->create(['subject' => 'Theirs high', 'priority' => 'high']);
        Ticket::factory()->forAgent($this->agent)->create(['subject' => 'Mine low', 'priority' => 'low']);

        $this->actingAs($this->agent)
            ->get('/?assignee='.$this->agent->id.'&priority=high')
            ->assertOk()
            ->assertSee('Mine high')
            ->assertDontSee('Theirs high')
            ->assertDontSee('Mine low');
    }

    public function test_an_agent_can_take_a_ticket(): void
    {
        $ticket = Ticket::factory()->create(['assignee_id' => null]);

        $this->actingAs($this->agent)
            ->patch(route('tickets.update', $ticket), ['assignee_id' => $this->agent->id])
            ->assertRedirect();

        $this->assertSame($this->agent->id, $ticket->fresh()->assignee_id);
    }

    public function test_the_first_reply_stamps_the_first_response_and_the_second_does_not_move_it(): void
    {
        $this->travelTo(Carbon::parse('2026-12-07 09:00:00'));
        $ticket = Ticket::factory()->create(['first_responded_at' => null]);

        $this->actingAs($this->agent)->post(route('tickets.reply', $ticket), ['body' => 'Looking now.']);
        $first = $ticket->fresh()->first_responded_at;

        $this->travel(30)->minutes();
        $this->actingAs($this->agent)->post(route('tickets.reply', $ticket), ['body' => 'Fixed.']);

        $this->assertNotNull($first);
        $this->assertTrue($first->equalTo($ticket->fresh()->first_responded_at));
        $this->assertSame(2, $ticket->replies()->count());
    }

    public function test_a_canned_reply_is_counted_when_it_is_used(): void
    {
        $ticket = Ticket::factory()->create();
        $canned = CannedReply::create([
            'title' => 'We have your ticket',
            'body' => 'Hi {{requester_name}}, this is {{ticket_reference}}.',
        ]);

        $this->actingAs($this->agent)->post(route('tickets.reply', $ticket), [
            'body' => 'Hi Salma, this is HD-1001.',
            'canned_reply_id' => $canned->id,
        ]);

        $this->assertSame(1, $canned->fresh()->use_count);
        $this->assertSame($canned->id, Reply::sole()->canned_reply_id);
    }

    public function test_pausing_for_the_customer_moves_the_ticket_to_waiting_and_resuming_brings_it_back(): void
    {
        $ticket = Ticket::factory()->create();

        $this->actingAs($this->agent)
            ->post(route('tickets.pause', $ticket), ['reason' => TicketPause::WAITING_ON_CUSTOMER])
            ->assertSessionHasNoErrors();

        $ticket->refresh();
        $this->assertSame(TicketStatus::PendingCustomer, $ticket->status);
        $this->assertTrue($ticket->isPaused());

        $this->actingAs($this->agent)->post(route('tickets.resume', $ticket));

        $ticket->refresh();
        $this->assertSame(TicketStatus::Open, $ticket->status);
        $this->assertFalse($ticket->isPaused());
    }

    public function test_pausing_for_a_third_party_leaves_the_status_alone(): void
    {
        $ticket = Ticket::factory()->create();

        $this->actingAs($this->agent)
            ->post(route('tickets.pause', $ticket), ['reason' => TicketPause::WAITING_ON_THIRD_PARTY]);

        $this->assertSame(TicketStatus::Open, $ticket->fresh()->status);
        $this->assertTrue($ticket->fresh()->isPaused());
    }

    public function test_a_second_pause_is_refused_with_an_error_instead_of_a_500(): void
    {
        $ticket = Ticket::factory()->create();

        $this->actingAs($this->agent)->post(route('tickets.pause', $ticket), ['reason' => TicketPause::INTERNAL_REVIEW]);
        $this->actingAs($this->agent)
            ->post(route('tickets.pause', $ticket), ['reason' => TicketPause::INTERNAL_REVIEW])
            ->assertSessionHasErrors('pause');

        $this->assertSame(1, $ticket->pauses()->count());
    }

    public function test_resolving_a_paused_ticket_closes_the_pause(): void
    {
        $ticket = Ticket::factory()->create();
        $this->actingAs($this->agent)->post(route('tickets.pause', $ticket), ['reason' => TicketPause::WAITING_ON_CUSTOMER]);

        $this->actingAs($this->agent)->post(route('tickets.resolve', $ticket));

        $ticket->refresh();

        $this->assertSame(TicketStatus::Resolved, $ticket->status);
        $this->assertNotNull($ticket->resolved_at);
        $this->assertFalse($ticket->isPaused());
    }

    public function test_a_resolved_ticket_can_be_reopened(): void
    {
        $ticket = Ticket::factory()->create([
            'status' => TicketStatus::Resolved,
            'resolved_at' => now()->subHour(),
        ]);

        $this->actingAs($this->agent)->post(route('tickets.reopen', $ticket));

        $ticket->refresh();

        $this->assertSame(TicketStatus::Open, $ticket->status);
        $this->assertNull($ticket->resolved_at);
    }

    public function test_a_canned_reply_fills_its_placeholders_and_leaves_unknown_ones_alone(): void
    {
        $canned = CannedReply::create([
            'title' => 'Greeting',
            'body' => 'Hi {{requester_name}}, about {{ticket_reference}}. {{unknown}} stays.',
        ]);

        $rendered = $canned->render([
            'requester_name' => 'Salma',
            'ticket_reference' => 'HD-1001',
        ]);

        $this->assertSame('Hi Salma, about HD-1001. {{unknown}} stays.', $rendered);
    }
}
