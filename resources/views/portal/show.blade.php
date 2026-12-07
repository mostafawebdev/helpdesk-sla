<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $ticket->reference }} · {{ config('app.name', 'Beacon Desk') }}</title>
    <link rel="stylesheet" href="{{ asset('css/app.css') }}">
</head>
<body>
<div class="portal-shell">
    <div class="portal-brand">
        <span class="brand-mark">BD</span>
        <span>{{ config('app.name', 'Beacon Desk') }} support</span>
    </div>

    @if (session('status'))
        <div class="flash" role="status">{{ session('status') }}</div>
    @endif

    @if ($errors->any())
        <div class="errors" role="alert">
            <ul>
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="ticket-head">
        <span class="reference">{{ $ticket->reference }}</span>
        <span class="badge badge-done">{{ $ticket->status->label() }}</span>
    </div>

    <h1>{{ $ticket->subject }}</h1>
    <p class="muted">Opened {{ $ticket->created_at->format('j M Y') }} by {{ $ticket->requester_name }}.</p>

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
                <div class="bubble bubble-agent">
                    <div class="bubble-meta">
                        <strong>{{ $reply->author_name }}</strong>
                        <span>{{ $reply->created_at->format('j M, H:i') }}</span>
                    </div>
                    <p>{{ $reply->body }}</p>
                </div>
            @endforeach
        </div>

        <form method="post" action="{{ route('portal.reply', $ticket) }}" class="stack">
            @csrf
            <label>
                <span>Add a reply</span>
                <textarea name="body" rows="4" required placeholder="Anything else we should know?">{{ old('body') }}</textarea>
            </label>
            <div class="page-actions">
                <button type="submit" class="btn btn-primary">Send</button>
            </div>
        </form>
    </section>

    <p class="muted small">
        Keep this page's link: it is how you get back to this ticket. Replies here start our response clock again.
    </p>
</div>
</body>
</html>
