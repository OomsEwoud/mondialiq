<?php

namespace App\Http\Controllers\Leagues;

use App\Http\Controllers\Controller;
use App\Http\Requests\Leagues\RemoveLeagueMemberRequest;
use App\Models\Scoreboard;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

class RemoveLeagueMemberController extends Controller
{
    public function __invoke(RemoveLeagueMemberRequest $request, Scoreboard $scoreboard, User $member): RedirectResponse
    {
        DB::transaction(function () use ($request, $scoreboard, $member): void {
            $locked = Scoreboard::lockForUpdate()->findOrFail($scoreboard->id);
            abort_if($locked->owner_id === $member->id || $locked->owner_id !== $request->user()->id, 403);
            $locked->users()->detach($member->id);
        });

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('Member removed from the prediction group.'),
        ]);

        return to_route('leagues.members', $scoreboard);
    }
}
