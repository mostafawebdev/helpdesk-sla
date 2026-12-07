<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'Tickets') · {{ config('app.name', 'Beacon Desk') }}</title>
    <link rel="stylesheet" href="{{ asset('css/app.css') }}">
</head>
<body>
@auth
    <header class="topbar">
        <a class="brand" href="{{ route('tickets.index') }}">
            <span class="brand-mark">BD</span>
            <span>{{ config('app.name', 'Beacon Desk') }}</span>
        </a>

        <nav class="nav">
            <a href="{{ route('tickets.index') }}" class="{{ request()->routeIs('tickets.*') ? 'is-active' : '' }}">Tickets</a>
            <a href="{{ route('workload') }}" class="{{ request()->routeIs('workload') ? 'is-active' : '' }}">Workload</a>
            <a href="{{ route('canned.index') }}" class="{{ request()->routeIs('canned.*') ? 'is-active' : '' }}">Canned replies</a>
        </nav>

        <div class="topbar-right">
            <span class="who">{{ auth()->user()->name }}</span>
            <form method="post" action="{{ route('logout') }}">
                @csrf
                <button type="submit" class="btn btn-quiet btn-small">Sign out</button>
            </form>
        </div>
    </header>
@endauth

<main class="shell @guest shell-narrow @endguest">
    @if (session('status'))
        <div class="flash" role="status">{{ session('status') }}</div>
    @endif

    @if ($errors->any())
        <div class="errors" role="alert">
            <strong>{{ $errors->count() === 1 ? 'One problem' : $errors->count().' problems' }} to fix</strong>
            <ul>
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    @yield('content')
</main>
</body>
</html>
