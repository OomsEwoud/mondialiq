<?php

namespace App\Services\Prediction;

use App\Enums\PredictionTypes;
use App\Models\Fixture;
use App\Models\Prediction;
use App\Models\Scoreboard;
use App\Models\ScoreboardPrediction;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class UserPredictionScoringService
{
    private const MAX_POINTS = 20;

    public function __construct(
        private readonly PredictionScoreService $predictionScoreService,
    ) {}

    public function previewPoints(Fixture $fixture, Prediction $prediction): ?int
    {
        return $this->previewBreakdown($fixture, $prediction)['total'] ?? null;
    }

    public function previewBreakdown(Fixture $fixture, Prediction $prediction): ?array
    {
        if ($prediction->hasAwardedPoints()) {
            return null;
        }

        if ($fixture->fulltime_home_goals === null || $fixture->fulltime_away_goals === null) {
            return null;
        }

        return $this->breakdown($fixture, $prediction);
    }

    private function breakdown(Fixture $fixture, Prediction $prediction, array $rules = []): array
    {
        if ($prediction->home_goals !== null && $prediction->away_goals !== null) {
            return $this->predictionScoreService->breakdownWithRules(
                (int) $prediction->home_goals, (int) $prediction->away_goals,
                $fixture->fulltime_home_goals, $fixture->fulltime_away_goals, $rules);
        }

        $winner = match ($fixture->fulltime_home_goals <=> $fixture->fulltime_away_goals) {
            1 => $fixture->home_team_id, -1 => $fixture->away_team_id, default => null,
        };
        $correct = $prediction->source === PredictionTypes::User && $prediction->winner_id === $winner;
        $points = min((int) ($rules['correct_result_points'] ?? 8), (int) ($rules['exact_score_points'] ?? 20));

        return ['exactScore' => false, 'correctOutcome' => $correct, 'correctGoalDifference' => false,
            'correctHomeGoals' => false, 'correctAwayGoals' => false, 'correctTotalGoals' => false,
            'total' => $correct ? $points : 0,
            'items' => [['label' => 'Correct outcome', 'description' => 'Alleen de gekozen uitkomst telt.', 'points' => $points, 'earned' => $correct]]];
    }

    public function maxPoints(): int
    {
        return self::MAX_POINTS;
    }

    public function scoreFixture(Fixture $fixture): array
    {
        if (! $this->hasFinishedStatus($fixture)) {
            return [
                'scored' => 0,
                'skipped' => $fixture->predictions()->whereNull('points_awarded_at')->count(),
                'missing_final_score' => false,
            ];
        }

        if ($fixture->fulltime_home_goals === null || $fixture->fulltime_away_goals === null) {
            return [
                'scored' => 0,
                'skipped' => $fixture->predictions()->whereNull('points_awarded_at')->count(),
                'missing_final_score' => true,
            ];
        }

        $scored = 0;
        $skipped = 0;

        $fixture->predictions()->whereIn('source', ['user', 'ai'])->whereNull('points_awarded_at')
            ->select('id')->chunkById(100, function ($rows) use ($fixture, &$scored, &$skipped): void {
                foreach ($rows as $row) {
                    $awarded = DB::transaction(function () use ($row, $fixture): bool {
                        $game = Fixture::query()->lockForUpdate()->findOrFail($fixture->id);
                        $prediction = $game->predictions()->whereKey($row->id)->whereNull('points_awarded_at')->lockForUpdate()->first();
                        if (! $prediction || ! $this->hasFinishedStatus($game) || $game->fulltime_home_goals === null || $game->fulltime_away_goals === null) {
                            return false;
                        }
                        if ($prediction->source === PredictionTypes::Ai && $prediction->ai_publication !== null
                            && (! AiPublication::matches($prediction, $prediction->ai_publication, $game->kickoffAt(), [$game->home_team_id, $game->away_team_id])
                            || ($prediction->ai_publication['league_id'] ?? $game->league_id) !== $game->league_id
                            || ($prediction->ai_publication['season'] ?? $game->season) !== $game->season)) {
                            return false;
                        }
                        $prediction->setRelation('fixture', $game);
                        $global = $this->breakdown($game, $prediction);
                        $snapshot = ['version' => 2, 'result' => [$game->fulltime_home_goals, $game->fulltime_away_goals],
                            'global' => $global, 'groups' => $this->groupAwards($prediction)];
                        $prediction->forceFill(['points' => $global['total'], 'points_awarded_at' => now('UTC'), 'award_snapshot' => $snapshot])->save();

                        return true;
                    }, 3);
                    $awarded ? $scored++ : $skipped++;
                }
            });

        return ['scored' => $scored, 'skipped' => $skipped, 'missing_final_score' => false];
    }

    private function groupAwards(Prediction $prediction): array
    {
        $user = $prediction->user;
        $awards = [];
        if (! $user) {
            return [];
        }
        foreach ($user->scoreboards()->orderBy('scoreboards.id')->lockForUpdate()->get() as $board) {
            if ($board->pivot->joined_at !== null && CarbonImmutable::parse($board->pivot->joined_at, 'UTC')->greaterThanOrEqualTo($prediction->fixture->kickoffAt())) {
                continue;
            }
            $rules = $board->effectiveRules();
            $base = $this->breakdown($prediction->fixture, $prediction, $rules);
            $boosted = ! $user->is_system_user && $board->scoreboardPredictions()->where('prediction_id', $prediction->id)->where('is_boosted', true)->exists();
            $bonus = $boosted && $board->boostedPredictionsEnabled() && $base['correctOutcome']
                && $this->numericConfidence($prediction->confidence) >= $this->numericConfidence($board->boostedConfidenceThreshold())
                    ? (int) $board->scoringRule('boosted_prediction_bonus_points', 2) : 0;
            $awards[$board->id] = ['rules' => $rules, 'base' => $base['total'], 'bonus' => $bonus,
                'points' => $base['total'] + $bonus, 'is_boosted' => $boosted];
        }

        return $awards;
    }

    public function syncScoreboardPredictions(Prediction $prediction): void
    {
        if (! $prediction->points_awarded_at || ! $prediction->fixture || ! $this->hasFinishedStatus($prediction->fixture)
            || $prediction->fixture->fulltime_home_goals === null || $prediction->fixture->fulltime_away_goals === null) {
            return;
        }

        $awards = $prediction->award_snapshot['groups'] ?? $this->groupAwards($prediction);
        foreach ($awards as $id => $award) {
            $record = ScoreboardPrediction::query()->firstOrNew(['scoreboard_id' => $id, 'prediction_id' => $prediction->id]);
            if ($record->points_awarded_at === null) {
                $record->fill(['is_boosted' => $award['is_boosted'], 'points' => $award['points'], 'points_awarded_at' => $prediction->points_awarded_at])->save();
            }
        }
    }

    public function repairMissingAwards(): int
    {
        $restored = 0;
        Prediction::query()->whereNotNull('award_snapshot')->whereNotNull('points_awarded_at')
            ->select(['id', 'award_snapshot', 'points_awarded_at'])->chunkById(200, function ($rows) use (&$restored): void {
                $ids = $rows->pluck('id');
                $records = ScoreboardPrediction::whereIn('prediction_id', $ids)->get()->groupBy('prediction_id');
                $boards = Scoreboard::whereIn('id', $rows->flatMap(fn ($row) => array_keys($row->award_snapshot['groups']))->unique())->pluck('id')->all();
                foreach ($rows as $row) {
                    foreach ($row->award_snapshot['groups'] as $id => $award) {
                        if (! in_array($id, $boards, true) || $records->get($row->id, collect())->where('scoreboard_id', $id)->whereNotNull('points_awarded_at')->isNotEmpty()) {
                            continue;
                        }
                        DB::transaction(function () use ($id, $row, $award, &$restored): void {
                            if (! Prediction::lockForUpdate()->find($row->id) || ! Scoreboard::lockForUpdate()->find($id)) {
                                return;
                            }
                            $record = ScoreboardPrediction::query()->firstOrNew(['scoreboard_id' => $id, 'prediction_id' => $row->id]);
                            if (! $record->points_awarded_at) {
                                $record->fill(['is_boosted' => $award['is_boosted'], 'points' => $award['points'], 'points_awarded_at' => $row->points_awarded_at])->save();
                                $restored++;
                            }
                        });
                    }
                }
            });

        return $restored;
    }

    private function numericConfidence(?string $confidence): ?int
    {
        return match ($confidence) {
            'high' => 100,
            'medium' => 50,
            'low' => 25,
            default => is_numeric($confidence) ? (int) $confidence : null,
        };
    }

    private function hasFinishedStatus(Fixture $fixture): bool
    {
        return in_array($fixture->status_short, Fixture::FINISHED_STATUS_SHORTS, true);
    }
}
