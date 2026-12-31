<?php

namespace App\Http\Controllers\Pages;

use App\Http\Controllers\Controller;
use App\Http\Resources\MatchDetailsResource;
use App\Models\Fixture;
use App\Services\Football\DataSettings;
use App\Support\Competition\CompetitionContext;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class MatchDetailsController extends Controller
{
    public function __invoke(Fixture $fixture, Request $request): Response
    {
        $context = app(CompetitionContext::class);
        $allowed = DataSettings::explicit() ? $context->configured(Fixture::query()) : $context->withoutArchive(Fixture::query());
        abort_unless($allowed->whereKey($fixture->id)->exists(), 404);
        $fixture->loadMatchDetails($request->user());

        return Inertia::render('match-details', [
            'match' => MatchDetailsResource::make($fixture)->resolve(),
        ]);
    }
}
