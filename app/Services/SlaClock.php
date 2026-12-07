<?php

namespace App\Services;

use App\Enums\SlaState;
use App\Models\SlaPolicy;
use App\Models\Ticket;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use RuntimeException;

/**
 * The SLA clock for one ticket.
 *
 * Deadlines are stored on the ticket and moved forward by exactly the time the
 * ticket spent paused. Nothing is recomputed from the pause history on read,
 * so a query can sort by deadline and an auditor can see the number an agent saw.
 */
class SlaClock
{
    /** A ticket is "at risk" once less than this share of its window is left. */
    public const AT_RISK_PERCENT = 25;

    public function start(Ticket $ticket, SlaPolicy $policy, ?CarbonInterface $at = null): Ticket
    {
        $at = $at ? Carbon::instance($at->toDateTime()) : now();

        $ticket->first_response_minutes = $policy->first_response_minutes;
        $ticket->resolution_minutes = $policy->resolution_minutes;
        $ticket->first_response_due_at = $at->copy()->addMinutes($policy->first_response_minutes);
        $ticket->resolution_due_at = $at->copy()->addMinutes($policy->resolution_minutes);

        return $ticket;
    }

    public function pause(Ticket $ticket, string $reason, ?int $userId = null, ?CarbonInterface $at = null): Ticket
    {
        if ($ticket->isPaused()) {
            throw new RuntimeException('This ticket is already paused.');
        }

        if (! $ticket->status->isLive()) {
            throw new RuntimeException('Only open tickets can be paused.');
        }

        $ticket->pauses()->create([
            'reason' => $reason,
            'paused_at' => $at ? Carbon::instance($at->toDateTime()) : now(),
        ]);

        $ticket->unsetRelation('openPause');

        return $ticket;
    }

    /**
     * Close the open pause and push both deadlines forward by the time it took.
     * A deadline that has already passed is shifted too: the clock stopped for
     * that long, so the time it owes the customer is the same either way.
     */
    public function resume(Ticket $ticket, ?int $userId = null, ?CarbonInterface $at = null): Ticket
    {
        $pause = $ticket->openPause()->first();

        if ($pause === null) {
            throw new RuntimeException('This ticket is not paused.');
        }

        $at = $at ? Carbon::instance($at->toDateTime()) : now();
        $pausedFor = (int) round($pause->paused_at->diffInSeconds($at) / 60);

        $pause->update(['resumed_at' => $at, 'resumed_by' => $userId]);

        if ($ticket->first_responded_at === null) {
            $ticket->first_response_due_at = $ticket->first_response_due_at->addMinutes($pausedFor);
        }

        if (! $ticket->isResolved()) {
            $ticket->resolution_due_at = $ticket->resolution_due_at->addMinutes($pausedFor);
        }

        $ticket->unsetRelation('openPause');

        return $ticket;
    }

    public function state(Ticket $ticket, ?CarbonInterface $now = null): SlaState
    {
        if ($ticket->isPaused()) {
            return SlaState::Paused;
        }

        if ($ticket->isResolved()) {
            return $ticket->resolved_at !== null && $ticket->resolved_at->lte($ticket->resolution_due_at)
                ? SlaState::Met
                : SlaState::Missed;
        }

        $remaining = $this->remainingMinutes($ticket, $now);

        if ($remaining < 0) {
            return SlaState::Breached;
        }

        $atRiskAt = (int) ceil($ticket->activeWindowMinutes() * self::AT_RISK_PERCENT / 100);

        return $remaining <= $atRiskAt ? SlaState::AtRisk : SlaState::OnTrack;
    }

    /** Minutes left before the active deadline. Negative once it has passed. */
    public function remainingMinutes(Ticket $ticket, ?CarbonInterface $now = null): int
    {
        $now = $now ? Carbon::instance($now->toDateTime()) : now();

        return (int) round($now->diffInSeconds($ticket->activeDueAt(), false) / 60);
    }

    /** Human summary for the ticket page: "3h 20m left" or "1h 5m over". */
    public function describeRemaining(Ticket $ticket, ?CarbonInterface $now = null): string
    {
        $minutes = $this->remainingMinutes($ticket, $now);
        $absolute = abs($minutes);
        $hours = intdiv($absolute, 60);
        $rest = $absolute % 60;

        $span = $hours > 0 ? "{$hours}h {$rest}m" : "{$rest}m";

        return $minutes < 0 ? $span.' over' : $span.' left';
    }
}
