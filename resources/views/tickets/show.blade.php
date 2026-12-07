@extends('layout')

@section('title', $ticket->reference)

@section('content')
    <div class="page-head">
        <div>
            <div class="ticket-head">
                <span class="reference">{{ $ticket->reference }}</span>
                @include('partials.sla-badge', ['state' => $state])
                <span class="badge badge-idle">{{ $ticket->priority->label() }}</span>
                <span class="badge badge-done">{{ $ticket->status->label() }}</span>
            </div>
            <h1>{{ $ticket->subject }}</h1>
            <p class="muted">
                {{ $ticket->requester_name }} · {{ $ticket->requester_email }} ·
                opened {{ $ticket->created_at->format('j M Y H:i') }}
            </p>
        </div>
        <div class="page-actions">
            <a class="btn btn-quiet btn-small" href="{{ route('portal.show', $ticket) }}" target="_blank" rel="noopener">Customer view</a>
        </div>
    </div>

    <div class="split">
        <div>
            <section class="card">
                <div class="timeline">
                    <div class="bubble bubble-customer">
                        <div class="bubble-meta">
                            <strong>{{ $ticket->requester_name }}</strong>
                            <span>{{ $ticket->created_at->format('j M, H:i') }}</span>
                        </div>
                        <p>{{ $ticket->body }}</p>
                    </div>

                    @foreach ($ticket->replies as $reply)
                        <div class="bubble {{ $reply->isFromAgent() ? 'bubble-agent' : 'bubble-customer' }}">
                            <div class="bubble-meta">
                                <strong>{{ $reply->author_name }}{{ $reply->isFromAgent() ? ' (agent)' : '' }}</strong>
                                <span>
                                    @if ($reply->cannedReply)
                                        from canned reply · {{ $reply->cannedReply->title }} ·
                                    @endif
                                    {{ $reply->created_at->format('j M, H:i') }}
                                </span>
                            </div>
                            <p>{{ $reply->body }}</p>
                        </div>
                    @endforeach
                </div>

                <form method="post" action="{{ route('tickets.reply', $ticket) }}" class="stack">
                    @csrf

                    @if ($cannedReplies->isNotEmpty())
                        <label>
                            <span>Canned reply <em class="muted">(fills the box below)</em></span>
                            <select id="canned-picker">
                                <option value="">Choose one…</option>
                                @foreach ($cannedReplies as $canned)
                                    <option value="{{ $canned->id }}"
                                            data-title="{{ $canned->title }}"
                                            data-body="{{ $canned->body }}">{{ $canned->title }}</option>
                                @endforeach
                            </select>
                        </label>
                    @endif

                    <label>
                        <span>Reply to {{ $ticket->requester_name }}</span>
                        <textarea name="body" id="reply-body" rows="5" required>{{ old('body') }}</textarea>
                        @error('body') <em class="field-error">{{ $message }}</em> @enderror
                    </label>

                    <input type="hidden" name="canned_reply_id" id="canned-id" value="">

                    <div class="page-actions">
                        <button type="submit" class="btn btn-primary">Send reply</button>
                        @if ($ticket->first_responded_at === null)
                            <span class="muted small">This is the first reply, so it stops the first-response clock.</span>
                        @endif
                    </div>
                </form>
            </section>
        </div>

        <div>
            <section class="card">
                <div class="card-head">
                    <h2>SLA</h2>
                    @include('partials.sla-badge', ['state' => $state])
                </div>

                <div class="sla-panel">
                    <div>
                        <div class="sla-clock">{{ $remaining }}</div>
                        <div class="muted small">
                            {{ $ticket->first_responded_at === null ? 'until first response' : 'until resolution' }}
                        </div>
                    </div>

                    <div class="sla-row">
                        <span>First response due</span>
                        <span class="mono">{{ $ticket->first_response_due_at->format('j M H:i') }}</span>
                    </div>
                    <div class="sla-row">
                        <span>First response sent</span>
                        <span class="mono">{{ $ticket->first_responded_at?->format('j M H:i') ?? '—' }}</span>
                    </div>
                    <div class="sla-row">
                        <span>Resolution due</span>
                        <span class="mono">{{ $ticket->resolution_due_at->format('j M H:i') }}</span>
                    </div>
                    <div class="sla-row">
                        <span>Policy</span>
                        <span class="mono">{{ $ticket->first_response_minutes }}m / {{ $ticket->resolution_minutes }}m</span>
                    </div>
                    <div class="sla-row">
                        <span>Paused for</span>
                        <span class="mono">{{ $pausedMinutes }} min</span>
                    </div>
                </div>

                <div class="card-head" style="margin-top: 18px;">
                    <h2>Clock</h2>
                </div>

                @if ($ticket->isPaused())
                    <form method="post" action="{{ route('tickets.resume', $ticket) }}">
                        @csrf
                        <p class="muted small">
                            Paused since {{ $ticket->openPause?->paused_at?->format('j M H:i') }}
                            ({{ $ticket->openPause?->label() }}). Resuming pushes both deadlines forward.
                        </p>
                        <button type="submit" class="btn btn-primary btn-small">Resume clock</button>
                    </form>
                @elseif ($ticket->status->isLive())
                    <form method="post" action="{{ route('tickets.pause', $ticket) }}" class="pause-form">
                        @csrf
                        <label>
                            <span>Reason</span>
                            <select name="reason">
                                @foreach ($pauseReasons as $value => $label)
                                    <option value="{{ $value }}">{{ $label }}</option>
                                @endforeach
                            </select>
                        </label>
                        <button type="submit" class="btn btn-small">Pause clock</button>
                    </form>
                @else
                    <p class="muted small">The clock is stopped: this ticket is {{ strtolower($ticket->status->label()) }}.</p>
                @endif

                <div class="page-actions" style="margin-top: 14px;">
                    @if ($ticket->isResolved())
                        <form method="post" action="{{ route('tickets.reopen', $ticket) }}">
                            @csrf
                            <button type="submit" class="btn btn-small">Reopen</button>
                        </form>
                    @else
                        <form method="post" action="{{ route('tickets.resolve', $ticket) }}">
                            @csrf
                            <button type="submit" class="btn btn-small">Mark resolved</button>
                        </form>
                    @endif
                </div>

                @if ($ticket->pauses->isNotEmpty())
                    <div class="card-head" style="margin-top: 18px;">
                        <h2>Pause history</h2>
                    </div>
                    <ul class="pause-list">
                        @foreach ($ticket->pauses as $pause)
                            <li>
                                <strong>{{ $pause->label() }}</strong><br>
                                <span class="muted small">
                                    {{ $pause->paused_at->format('j M H:i') }} →
                                    {{ $pause->resumed_at?->format('j M H:i') ?? 'still paused' }}
                                    · {{ $pause->minutes() }} min
                                </span>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>

            <section class="card">
                <div class="card-head"><h2>Owner</h2></div>
                <form method="post" action="{{ route('tickets.update', $ticket) }}" class="pause-form">
                    @csrf
                    @method('patch')
                    <label>
                        <span>Assigned to</span>
                        <select name="assignee_id">
                            <option value="">Unassigned</option>
                            @foreach ($agents as $agent)
                                <option value="{{ $agent->id }}" @selected($ticket->assignee_id === $agent->id)>{{ $agent->name }}</option>
                            @endforeach
                        </select>
                    </label>
                    <button type="submit" class="btn btn-small">Save</button>
                </form>
            </section>
        </div>
    </div>

    <script>
        (function () {
            const picker = document.getElementById('canned-picker');
            const body = document.getElementById('reply-body');
            const idField = document.getElementById('canned-id');

            if (!picker || !body) return;

            const values = @json($placeholderValues);

            picker.addEventListener('change', function () {
                const option = picker.selectedOptions[0];
                idField.value = option.value || '';

                if (!option.value) return;

                let text = option.dataset.body || '';
                Object.keys(values).forEach(function (token) {
                    text = text.split(token).join(values[token]);
                });

                body.value = text;
                body.focus();
            });
        })();
    </script>
@endsection
