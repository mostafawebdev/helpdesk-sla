<?php

namespace App\Http\Controllers;

use App\Enums\Priority;
use App\Enums\TicketStatus;
use App\Http\Requests\ReplyRequest;
use App\Http\Requests\TicketRequest;
use App\Models\CannedReply;
use App\Models\Reply;
use App\Models\SlaPolicy;
use App\Models\Ticket;
use App\Models\TicketPause;
use App\Models\User;
use App\Services\SlaClock;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class TicketController extends Controller
{
    public function __construct(private readonly SlaClock $clock)
    {
    }

    public function index(Request $request): View
    {
        $filters = $request->validate([
            'status' => ['nullable', Rule::in(['live', 'open', 'pending_customer', 'resolved', 'closed'])],
            'assignee' => ['nullable', 'integer'],
            'priority' => ['nullable', Rule::in(Priority::values())],
        ]);

        $status = $filters['status'] ?? 'live';

        $tickets = Ticket::query()
            ->with(['assignee', 'openPause'])
            ->when($status === 'live', fn ($q) => $q->live())
            ->when($status !== 'live', fn ($q) => $q->where('status', $status))
            ->when($filters['assignee'] ?? null, fn ($q, $id) => $q->where('assignee_id', $id))
            ->when($filters['priority'] ?? null, fn ($q, $p) => $q->where('priority', $p))
            ->orderBy('resolution_due_at')
            ->paginate(15)
            ->withQueryString();

        return view('tickets.index', [
            'tickets' => $tickets,
            'agents' => User::orderBy('name')->get(),
            'filters' => $filters + ['status' => $status],
            'states' => $tickets->getCollection()->mapWithKeys(
                fn (Ticket $ticket) => [$ticket->id => $this->clock->state($ticket)]
            )->all(),
            'remaining' => $tickets->getCollection()->mapWithKeys(
                fn (Ticket $ticket) => [$ticket->id => $this->clock->describeRemaining($ticket)]
            )->all(),
        ]);
    }

    public function create(): View
    {
        return view('tickets.create', [
            'agents' => User::orderBy('name')->get(),
            'priorities' => Priority::cases(),
        ]);
    }

    public function store(TicketRequest $request): RedirectResponse
    {
        $validated = $request->validated();
        $priority = Priority::from($validated['priority']);

        $ticket = new Ticket([
            'subject' => $validated['subject'],
            'body' => $validated['body'],
            'requester_name' => $validated['requester_name'],
            'requester_email' => $validated['requester_email'],
            'status' => TicketStatus::Open,
            'priority' => $priority,
            'assignee_id' => $validated['assignee_id'] ?? null,
        ]);

        $this->clock->start($ticket, SlaPolicy::for($priority));
        $ticket->save();

        return redirect()
            ->route('tickets.show', $ticket)
            ->with('status', "Ticket {$ticket->reference} opened. First response due {$ticket->first_response_due_at->diffForHumans()}.");
    }

    public function show(Ticket $ticket): View
    {
        $ticket->load(['assignee', 'replies.author', 'pauses']);

        return view('tickets.show', [
            'ticket' => $ticket,
            'agents' => User::orderBy('name')->get(),
            'cannedReplies' => CannedReply::orderBy('title')->get(),
            'pauseReasons' => TicketPause::REASONS,
            'state' => $this->clock->state($ticket),
            'remaining' => $this->clock->describeRemaining($ticket),
            'pausedMinutes' => (int) $ticket->pauses->sum(fn (TicketPause $pause) => $pause->minutes()),
            'placeholderValues' => [
                '{{requester_name}}' => $ticket->requester_name,
                '{{agent_name}}' => auth()->user()->name,
                '{{ticket_reference}}' => $ticket->reference,
                '{{ticket_subject}}' => $ticket->subject,
            ],
        ]);
    }

    public function update(Request $request, Ticket $ticket): RedirectResponse
    {
        $validated = $request->validate([
            'assignee_id' => ['nullable', 'integer', Rule::exists('users', 'id')],
        ]);

        $ticket->assignee_id = $validated['assignee_id'] ?? null;
        $ticket->save();

        return back()->with('status', 'Ticket updated.');
    }

    public function reply(ReplyRequest $request, Ticket $ticket): RedirectResponse
    {
        $validated = $request->validated();

        $ticket->replies()->create([
            'author_type' => Reply::AGENT,
            'user_id' => $request->user()->id,
            'author_name' => $request->user()->name,
            'body' => $validated['body'],
            'canned_reply_id' => $validated['canned_reply_id'] ?? null,
        ]);

        if ($canned = CannedReply::find($validated['canned_reply_id'] ?? null)) {
            $canned->increment('use_count');
        }

        // The first agent reply stops the first-response clock for good.
        if ($ticket->first_responded_at === null) {
            $ticket->first_responded_at = now();
        }

        if ($ticket->status === TicketStatus::PendingCustomer) {
            $ticket->status = TicketStatus::Open;
        }

        $ticket->save();

        return back()->with('status', 'Reply sent.');
    }

    public function pause(Request $request, Ticket $ticket): RedirectResponse
    {
        $validated = $request->validate([
            'reason' => ['required', Rule::in(array_keys(TicketPause::REASONS))],
        ]);

        try {
            $this->clock->pause($ticket, $validated['reason'], $request->user()->id);
        } catch (\RuntimeException $e) {
            return back()->withErrors(['pause' => $e->getMessage()]);
        }

        if ($validated['reason'] === TicketPause::WAITING_ON_CUSTOMER) {
            $ticket->status = TicketStatus::PendingCustomer;
            $ticket->save();
        }

        return back()->with('status', 'Clock paused. Deadlines move forward by the paused time.');
    }

    public function resume(Request $request, Ticket $ticket): RedirectResponse
    {
        try {
            $this->clock->resume($ticket, $request->user()->id);
        } catch (\RuntimeException $e) {
            return back()->withErrors(['pause' => $e->getMessage()]);
        }

        if ($ticket->status === TicketStatus::PendingCustomer) {
            $ticket->status = TicketStatus::Open;
        }

        $ticket->save();

        return back()->with('status', 'Clock running again. Deadlines pushed forward by the paused time.');
    }

    public function resolve(Request $request, Ticket $ticket): RedirectResponse
    {
        if ($ticket->isPaused()) {
            $this->clock->resume($ticket, $request->user()->id);
        }

        $ticket->status = TicketStatus::Resolved;
        $ticket->resolved_at = now();
        $ticket->save();

        return back()->with('status', 'Ticket resolved.');
    }

    public function reopen(Ticket $ticket): RedirectResponse
    {
        $ticket->status = TicketStatus::Open;
        $ticket->resolved_at = null;
        $ticket->save();

        return back()->with('status', 'Ticket reopened.');
    }
}
