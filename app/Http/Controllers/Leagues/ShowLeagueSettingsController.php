<?php

namespace App\Http\Controllers\Leagues;

use App\Http\Controllers\Controller;
use App\Models\Scoreboard;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ShowLeagueSettingsController extends Controller
{
    public function __invoke(Request $request, Scoreboard $scoreboard): Response
    {
        $this->authorize('manage', $scoreboard);

        return Inertia::render('league-settings', [
            'league' => $this->leagueAttributes($scoreboard),
        ]);
    }

    private function leagueAttributes(Scoreboard $scoreboard): array
    {
        return [
            'id' => $scoreboard->id,
            'name' => $scoreboard->name,
            'description' => $scoreboard->description,
            'icon' => $scoreboard->icon,
            'accentColor' => $scoreboard->accent_color,
            'code' => $scoreboard->code,
            'rewardTitle' => $scoreboard->reward_title,
            'rewardDescription' => $scoreboard->reward_description,
            'visibility' => $scoreboard->visibility,
            'isActive' => $scoreboard->is_active,
            'scoringRules' => $scoreboard->effectiveRules(),
            'showHref' => route('leagues.show', $scoreboard),
            'joinHref' => route('leagues.join', ['code' => $scoreboard->code]),
            'settingsHref' => route('leagues.settings', $scoreboard),
            'membersHref' => route('leagues.members', $scoreboard),
            'canManage' => true,
            'membersCount' => $scoreboard->users()->count(),
        ];
    }
}
