<?php

namespace App\Http\Controllers;

use App\Enums\SlaState;
use App\Models\Ticket;
use App\Models\User;
use App\Services\SlaClock;
use Illuminate\View\View;

class WorkloadController extends Controller
{
    public function __invoke(SlaClock $clock): View
    {
        $open = Ticket::query()->live()->with(['assignee', 'openPause'])->get();

        $rows = User::orderBy('name')->get()->map(function (User $agent) use ($open, $clock) {
            $mine = $open->where('assignee_id', $agent->id);

            return [
                'agent' => $agent,
                'open' => $mine->count(),
                'breached' => $mine->filter(fn (Ticket $t) => $clock->state($t) === SlaState::Breached)->count(),
                'at_risk' => $mine->filter(fn (Ticket $t) => $clock->state($t) === SlaState::AtRisk)->count(),
                'paused' => $mine->filter(fn (Ticket $t) => $t->isPaused())->count(),
                'oldest' => $mine->sortBy('created_at')->first(),
                'next_due' => $mine->sortBy(fn (Ticket $t) => $t->activeDueAt())->first(),
            ];
        });

        return view('workload', [
            'rows' => $rows,
            'unassigned' => $open->whereNull('assignee_id')->count(),
            'total' => $open->count(),
        ]);
    }
}
