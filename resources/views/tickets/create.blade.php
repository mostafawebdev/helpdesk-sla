@extends('layout')

@section('title', 'New ticket')

@section('content')
    <div class="page-head">
        <div>
            <h1>New ticket</h1>
            <p class="muted">The deadline comes from the SLA policy for the priority you pick, and is copied onto the ticket.</p>
        </div>
    </div>

    <form method="post" action="{{ route('tickets.store') }}" class="card form-card">
        @csrf

        <div class="grid-2">
            <label class="span-2">
                <span>Subject</span>
                <input type="text" name="subject" required maxlength="160" value="{{ old('subject') }}" placeholder="Checkout fails with a 500 on the shipping step">
                @error('subject') <em class="field-error">{{ $message }}</em> @enderror
            </label>

            <label class="span-2">
                <span>What the customer wrote</span>
                <textarea name="body" rows="5" required>{{ old('body') }}</textarea>
                @error('body') <em class="field-error">{{ $message }}</em> @enderror
            </label>

            <label>
                <span>Requester name</span>
                <input type="text" name="requester_name" required maxlength="120" value="{{ old('requester_name') }}">
                @error('requester_name') <em class="field-error">{{ $message }}</em> @enderror
            </label>

            <label>
                <span>Requester email</span>
                <input type="email" name="requester_email" required maxlength="160" value="{{ old('requester_email') }}" placeholder="someone@customer.example">
                @error('requester_email') <em class="field-error">{{ $message }}</em> @enderror
            </label>

            <label>
                <span>Priority</span>
                <select name="priority" required>
                    @foreach ($priorities as $priority)
                        <option value="{{ $priority->value }}" @selected(old('priority', 'normal') === $priority->value)>{{ $priority->label() }}</option>
                    @endforeach
                </select>
                @error('priority') <em class="field-error">{{ $message }}</em> @enderror
            </label>

            <label>
                <span>Assign to</span>
                <select name="assignee_id">
                    <option value="">Leave unassigned</option>
                    @foreach ($agents as $agent)
                        <option value="{{ $agent->id }}" @selected((int) old('assignee_id') === $agent->id)>{{ $agent->name }}</option>
                    @endforeach
                </select>
                @error('assignee_id') <em class="field-error">{{ $message }}</em> @enderror
            </label>
        </div>

        <div class="page-actions" style="margin-top: 20px;">
            <button type="submit" class="btn btn-primary">Open ticket</button>
            <a class="btn btn-quiet" href="{{ route('tickets.index') }}">Cancel</a>
        </div>
    </form>
@endsection
