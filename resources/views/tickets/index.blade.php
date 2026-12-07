@extends('layout')

@section('title', 'Tickets')

@section('content')
    <div class="page-head">
        <div>
            <h1>Tickets</h1>
            <p class="muted">{{ $tickets->total() }} {{ \Illuminate\Support\Str::plural('ticket', $tickets->total()) }} · sorted by the deadline that comes first</p>
        </div>
        <div class="page-actions">
            <a class="btn btn-primary" href="{{ route('tickets.create') }}">New ticket</a>
        </div>
    </div>

    <form method="get" action="{{ route('tickets.index') }}" class="filters">
        <label>
            <span>Status</span>
            <select name="status" onchange="this.form.submit()">
                @foreach (['live' => 'Live', 'open' => 'Open', 'pending_customer' => 'Waiting on customer', 'resolved' => 'Resolved', 'closed' => 'Closed'] as $value => $label)
                    <option value="{{ $value }}" @selected(($filters['status'] ?? 'live') === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </label>

        <label>
            <span>Agent</span>
            <select name="assignee" onchange="this.form.submit()">
                <option value="">Anyone</option>
                @foreach ($agents as $agent)
                    <option value="{{ $agent->id }}" @selected((int) ($filters['assignee'] ?? 0) === $agent->id)>{{ $agent->name }}</option>
                @endforeach
            </select>
        </label>

        <label>
            <span>Priority</span>
            <select name="priority" onchange="this.form.submit()">
                <option value="">Any</option>
                @foreach (\App\Enums\Priority::cases() as $priority)
                    <option value="{{ $priority->value }}" @selected(($filters['priority'] ?? '') === $priority->value)>{{ $priority->label() }}</option>
                @endforeach
            </select>
        </label>

        <noscript><button type="submit" class="btn btn-small">Apply</button></noscript>
    </form>

    <section class="card">
        @if ($tickets->isEmpty())
            <p class="empty">No tickets match. Clear a filter or open a new one.</p>
        @else
            <table class="table">
                <thead>
                    <tr>
                        <th>Reference</th>
                        <th>Subject</th>
                        <th>Priority</th>
                        <th>Agent</th>
                        <th>Status</th>
                        <th>SLA</th>
                        <th class="num">Deadline</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($tickets as $ticket)
                        <tr>
                            <td class="nowrap"><a class="reference" href="{{ route('tickets.show', $ticket) }}">{{ $ticket->reference }}</a></td>
                            <td>
                                <a href="{{ route('tickets.show', $ticket) }}"><strong>{{ $ticket->subject }}</strong></a>
                                <div class="muted small">{{ $ticket->requester_name }} · {{ $ticket->requester_email }}</div>
                            </td>
                            <td class="nowrap">{{ $ticket->priority->label() }}</td>
                            <td class="nowrap">{{ $ticket->assignee?->name ?? 'Unassigned' }}</td>
                            <td class="nowrap">{{ $ticket->status->label() }}</td>
                            <td class="nowrap">
                                @include('partials.sla-badge', ['state' => $states[$ticket->id]])
                                <div class="muted small">{{ $remaining[$ticket->id] }}</div>
                            </td>
                            <td class="num nowrap">
                                {{ $ticket->activeDueAt()->format('j M H:i') }}
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </section>

    {{ $tickets->links() }}
@endsection
