<?php

namespace App\Http\Controllers;

use App\Models\CannedReply;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CannedReplyController extends Controller
{
    public function index(): View
    {
        return view('canned.index', [
            'replies' => CannedReply::orderBy('title')->get(),
            'placeholders' => CannedReply::placeholders(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        CannedReply::create($this->validated($request));

        return back()->with('status', 'Canned reply saved.');
    }

    public function update(Request $request, CannedReply $cannedReply): RedirectResponse
    {
        $cannedReply->update($this->validated($request));

        return back()->with('status', 'Canned reply updated.');
    }

    public function destroy(CannedReply $cannedReply): RedirectResponse
    {
        $cannedReply->delete();

        return back()->with('status', 'Canned reply deleted.');
    }

    /** @return array<string, mixed> */
    private function validated(Request $request): array
    {
        return $request->validate([
            'title' => ['required', 'string', 'max:120'],
            'body' => ['required', 'string', 'max:4000'],
        ]);
    }
}
