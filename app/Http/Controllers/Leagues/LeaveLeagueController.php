<?php

namespace App\Http\Controllers\Leagues;

use App\Http\Controllers\Controller;
use App\Http\Requests\Leagues\LeaveLeagueRequest;
use App\Models\Scoreboard;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

class LeaveLeagueController extends Controller
{
    public function __invoke(LeaveLeagueRequest $request, Scoreboard $scoreboard): RedirectResponse
    {
        DB::transaction(function () use ($request, $scoreboard): void {
            $locked = Scoreboard::lockForUpdate()->findOrFail($scoreboard->id);
            abort_if($locked->owner_id === $request->user()->id, 403);
            $locked->users()->detach($request->user()->id);
        });

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('You left :group.', ['group' => $scoreboard->name]),
        ]);

        return to_route('social');
    }
}
