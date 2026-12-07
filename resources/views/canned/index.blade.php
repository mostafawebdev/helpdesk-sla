@extends('layout')

@section('title', 'Canned replies')

@section('content')
    <div class="page-head">
        <div>
            <h1>Canned replies</h1>
            <p class="muted">
                Placeholders are replaced when an agent picks the reply:
                @foreach ($placeholders as $placeholder)
                    <code>{{ '{{'.$placeholder.'}}' }}</code>@if (! $loop->last), @endif
                @endforeach
            </p>
        </div>
    </div>

    <div class="split">
        <div>
            @forelse ($replies as $reply)
                <section class="card">
                    <form method="post" action="{{ route('canned.update', $reply) }}" class="stack">
                        @csrf
                        @method('patch')

                        <label>
                            <span>Title</span>
                            <input type="text" name="title" value="{{ $reply->title }}" required maxlength="120">
                        </label>

                        <label>
                            <span>Body</span>
                            <textarea name="body" rows="5" required>{{ $reply->body }}</textarea>
                        </label>

                        <div class="page-actions">
                            <button type="submit" class="btn btn-small">Save</button>
                            <span class="muted small">Used {{ $reply->use_count }} {{ \Illuminate\Support\Str::plural('time', $reply->use_count) }}</span>
                        </div>
                    </form>

                    <form method="post" action="{{ route('canned.destroy', $reply) }}" style="margin-top: 10px;"
                          onsubmit="return confirm('Delete this canned reply?');">
                        @csrf
                        @method('delete')
                        <button type="submit" class="btn btn-danger btn-small">Delete</button>
                    </form>
                </section>
            @empty
                <section class="card"><p class="empty">No canned replies yet. Write the first one on the right.</p></section>
            @endforelse
        </div>

        <div>
            <section class="card">
                <div class="card-head"><h2>New canned reply</h2></div>

                <form method="post" action="{{ route('canned.store') }}" class="stack">
                    @csrf

                    <label>
                        <span>Title</span>
                        <input type="text" name="title" required maxlength="120" value="{{ old('title') }}" placeholder="Waiting on customer">
                    </label>

                    <label>
                        <span>Body</span>
                        <textarea name="body" rows="6" required placeholder="Hi {{ '{{requester_name}}' }}, thanks for the detail. I have asked our shipping team about {{ '{{ticket_reference}}' }} and will come back to you today.">{{ old('body') }}</textarea>
                    </label>

                    <button type="submit" class="btn btn-primary btn-small">Save canned reply</button>
                </form>
            </section>
        </div>
    </div>
@endsection
