@extends('layout')

@section('title', 'Sign in')

@section('content')
    <div class="auth-card">
        <h1>Beacon Desk</h1>
        <p class="muted">Support tickets with SLA clocks that stop when the clock should stop.</p>

        <form method="post" action="{{ route('login') }}" class="stack">
            @csrf
            <label>
                <span>Email</span>
                <input type="email" name="email" value="{{ old('email', 'mariam@beacondesk.example') }}" required autofocus>
                @error('email') <em class="field-error">{{ $message }}</em> @enderror
            </label>
            <label>
                <span>Password</span>
                <input type="password" name="password" required>
                @error('password') <em class="field-error">{{ $message }}</em> @enderror
            </label>
            <button type="submit" class="btn btn-primary">Sign in</button>
        </form>

        <p class="demo-hint">
            Seeded demo account: <code>mariam@beacondesk.example</code> with password <code>password</code>.
            Every ticket, requester and company in the demo database is invented.
        </p>
    </div>
@endsection
