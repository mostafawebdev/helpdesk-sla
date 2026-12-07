@extends('layout')

@section('title', 'Workload')

@section('content')
    <div class="page-head">
        <div>
            <h1>Workload</h1>
            <p class="muted">{{ $total }} live {{ \Illuminate\Support\Str::plural('ticket', $total) }}, {{ $unassigned }} unassigned.</p>
        </div>
    </div>

    <section class="card">
        <table class="table">
            <thead>
                <tr>
                    <th>Agent</th>
                    <th class="num">Open</th>
                    <th class="num">At risk</th>
                    <th class="num">Breached</th>
                    <th class="num">Paused</th>
                    <th>Oldest ticket</th>
                    <th>Next deadline</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($rows as $row)
                    <tr>
                        <td><strong>{{ $row['agent']->name }}</strong><div class="muted small">{{ $row['agent']->email }}</div></td>
                        <td class="num strong">{{ $row['open'] }}</td>
                        <td class="num">
                            @if ($row['at_risk'] > 0)
                                <span class="badge badge-warn">{{ $row['at_risk'] }}</span>
                            @else
                                0
                            @endif
                        </td>
                        <td class="num">
                            @if ($row['breached'] > 0)
                                <span class="badge badge-bad">{{ $row['breached'] }}</span>
                            @else
                                0
                            @endif
                        </td>
                        <td class="num">{{ $row['paused'] }}</td>
                        <td>
                            @if ($row['oldest'])
                                <a href="{{ route('tickets.show', $row['oldest']) }}">{{ $row['oldest']->reference }}</a>
                                <div class="muted small">{{ $row['oldest']->subject }}</div>
                            @else
                                <span class="muted">—</span>
                            @endif
                        </td>
                        <td class="nowrap">
                            @if ($row['next_due'])
                                {{ $row['next_due']->activeDueAt()->format('j M H:i') }}
                            @else
                                <span class="muted">—</span>
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </section>
@endsection
