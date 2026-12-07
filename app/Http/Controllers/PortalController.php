<?php

namespace App\Http\Controllers;

use App\Enums\TicketStatus;
use App\Models\Reply;
use App\Models\Ticket;
use App\Services\SlaClock;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * The customer's side of a ticket. The reference in the URL is the only
 * credential: short, stable, and the thing they were given when they wrote in.
 */
class PortalController extends Controller
{
    public function __construct(private readonly SlaClock $clock)
    {
    }

    public function show(Ticket $ticket): View
    {
        $ticket->load(['replies' => fn ($q) => $q->where('author_type', Reply::AGENT)]);

        return view('portal.show', ['ticket' => $ticket]);
    }

    public function reply(Request $request, Ticket $ticket): RedirectResponse
    {
        $validated = $request->validate([
            'body' => ['required', 'string', 'max:5000'],
        ]);

        $ticket->replies()->create([
            'author_type' => Reply::CUSTOMER,
            'author_name' => $ticket->requester_name,
            'body' => $validated['body'],
        ]);

        // A customer reply is the event that starts the clock again.
        if ($ticket->isPaused()) {
            $this->clock->resume($ticket);
        }

        $ticket->status = TicketStatus::Open;
        $ticket->save();

        return back()->with('status', 'Thanks, your reply is with the team.');
    }
}
