<?php

namespace Tests\Feature;

use App\Enums\Priority;
use App\Enums\SlaState;
use App\Enums\TicketStatus;
use App\Models\SlaPolicy;
use App\Models\Ticket;
use App\Models\TicketPause;
use App\Services\SlaClock;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use RuntimeException;
use Tests\TestCase;

class SlaClockTest extends TestCase
{
    use RefreshDatabase;

    private SlaClock $clock;

    protected function setUp(): void
    {
        parent::setUp();

        $this->clock = app(SlaClock::class);

        SlaPolicy::create(['priority' => 'normal', 'first_response_minutes' => 240, 'resolution_minutes' => 1440]);
        SlaPolicy::create(['priority' => 'urgent', 'first_response_minutes' => 15, 'resolution_minutes' => 240]);
    }

    private function ticket(array $overrides = []): Ticket
    {
        return Ticket::create(array_merge([
            'subject' => 'Checkout returns a 500',
            'body' => 'It fails on the shipping step.',
            'requester_name' => 'Salma Adel',
            'requester_email' => 'salma@customer.example',
            'status' => TicketStatus::Open,
            'priority' => Priority::Normal,
            'first_response_minutes' => 240,
            'resolution_minutes' => 1440,
            'first_response_due_at' => now()->addMinutes(240),
            'resolution_due_at' => now()->addMinutes(1440),
        ], $overrides));
    }

    public function test_starting_the_clock_copies_the_policy_onto_the_ticket(): void
    {
        $this->travelTo(Carbon::parse('2026-12-07 09:00:00'));

        $ticket = new Ticket([
            'subject' => 'Invoice shows the old VAT rate',
            'body' => 'Body',
            'requester_name' => 'Omar Fathy',
            'requester_email' => 'omar@customer.example',
            'status' => TicketStatus::Open,
            'priority' => Priority::Urgent,
        ]);

        $this->clock->start($ticket, SlaPolicy::for(Priority::Urgent));

        $this->assertSame(15, $ticket->first_response_minutes);
        $this->assertSame(240, $ticket->resolution_minutes);
        $this->assertSame('2026-12-07 09:15', $ticket->first_response_due_at->format('Y-m-d H:i'));
        $this->assertSame('2026-12-07 13:00', $ticket->resolution_due_at->format('Y-m-d H:i'));
    }

    public function test_a_ticket_with_more_than_a_quarter_of_its_window_left_is_on_track(): void
    {
        $ticket = $this->ticket(['first_response_due_at' => now()->addMinutes(61)]);

        $this->assertSame(SlaState::OnTrack, $this->clock->state($ticket));
    }

    public function test_a_ticket_inside_the_last_quarter_of_its_window_is_at_risk(): void
    {
        $ticket = $this->ticket(['first_response_due_at' => now()->addMinutes(60)]);

        $this->assertSame(SlaState::AtRisk, $this->clock->state($ticket));
    }

    public function test_a_ticket_past_its_deadline_is_breached(): void
    {
        $ticket = $this->ticket(['first_response_due_at' => now()->subMinute()]);

        $this->assertSame(SlaState::Breached, $this->clock->state($ticket));
        $this->assertSame('1m over', $this->clock->describeRemaining($ticket));
    }

    public function test_the_clock_stops_while_paused_and_does_not_breach(): void
    {
        $this->travelTo(Carbon::parse('2026-12-07 09:00:00'));
        $ticket = $this->ticket(['first_response_due_at' => now()->addMinutes(30)]);

        $this->clock->pause($ticket, TicketPause::WAITING_ON_CUSTOMER);

        $this->travel(5)->hours();

        $this->assertSame(SlaState::Paused, $this->clock->state($ticket));
    }

    public function test_resuming_pushes_both_deadlines_forward_by_the_paused_time(): void
    {
        $this->travelTo(Carbon::parse('2026-12-07 09:00:00'));
        $ticket = $this->ticket();

        $this->clock->pause($ticket, TicketPause::WAITING_ON_CUSTOMER);

        $this->travel(90)->minutes();

        $this->clock->resume($ticket);

        $this->assertSame('2026-12-07 14:30', $ticket->first_response_due_at->format('Y-m-d H:i'));
        $this->assertSame('2026-12-08 10:30', $ticket->resolution_due_at->format('Y-m-d H:i'));
        $this->assertSame(90, $ticket->pauses()->sole()->minutes());
    }

    public function test_two_pauses_add_up(): void
    {
        $this->travelTo(Carbon::parse('2026-12-07 09:00:00'));
        $ticket = $this->ticket();

        $this->clock->pause($ticket, TicketPause::WAITING_ON_CUSTOMER);
        $this->travel(30)->minutes();
        $this->clock->resume($ticket);

        $this->travel(20)->minutes();
        $this->clock->pause($ticket, TicketPause::INTERNAL_REVIEW);
        $this->travel(45)->minutes();
        $this->clock->resume($ticket);

        $this->assertSame('2026-12-07 14:15', $ticket->first_response_due_at->format('Y-m-d H:i'));
        $this->assertCount(2, $ticket->pauses()->get());
    }

    public function test_a_deadline_that_passed_while_paused_is_still_pushed_forward(): void
    {
        $this->travelTo(Carbon::parse('2026-12-07 09:00:00'));
        $ticket = $this->ticket(['first_response_due_at' => now()->addMinutes(10)]);

        $this->clock->pause($ticket, TicketPause::WAITING_ON_THIRD_PARTY);
        $this->travel(3)->hours();
        $this->clock->resume($ticket);

        $this->assertSame(SlaState::AtRisk, $this->clock->state($ticket));
        $this->assertSame(10, $this->clock->remainingMinutes($ticket));
    }

    public function test_the_first_response_stops_the_first_clock_and_the_resolution_clock_takes_over(): void
    {
        $this->travelTo(Carbon::parse('2026-12-07 09:00:00'));
        $ticket = $this->ticket([
            'first_response_due_at' => now()->subHour(),
            'resolution_due_at' => now()->addHours(20),
        ]);

        $this->assertSame(SlaState::Breached, $this->clock->state($ticket));

        $ticket->first_responded_at = now();
        $ticket->save();

        $this->assertSame(SlaState::OnTrack, $this->clock->state($ticket));
    }

    public function test_a_resolution_inside_the_window_is_met_and_one_after_it_is_missed(): void
    {
        $met = $this->ticket([
            'status' => TicketStatus::Resolved,
            'resolved_at' => now()->addMinutes(30),
            'resolution_due_at' => now()->addMinutes(60),
        ]);

        $missed = $this->ticket([
            'status' => TicketStatus::Resolved,
            'resolved_at' => now()->addMinutes(90),
            'resolution_due_at' => now()->addMinutes(60),
        ]);

        $this->assertSame(SlaState::Met, $this->clock->state($met));
        $this->assertSame(SlaState::Missed, $this->clock->state($missed));
    }

    public function test_it_refuses_to_pause_a_ticket_twice(): void
    {
        $ticket = $this->ticket();
        $this->clock->pause($ticket, TicketPause::WAITING_ON_CUSTOMER);

        $this->expectException(RuntimeException::class);

        $this->clock->pause($ticket, TicketPause::INTERNAL_REVIEW);
    }

    public function test_it_refuses_to_pause_a_resolved_ticket(): void
    {
        $ticket = $this->ticket(['status' => TicketStatus::Resolved, 'resolved_at' => now()]);

        $this->expectException(RuntimeException::class);

        $this->clock->pause($ticket, TicketPause::WAITING_ON_CUSTOMER);
    }

    public function test_it_refuses_to_resume_a_ticket_that_is_not_paused(): void
    {
        $this->expectException(RuntimeException::class);

        $this->clock->resume($this->ticket());
    }
}
