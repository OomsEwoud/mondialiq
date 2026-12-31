<?php

namespace App\Services\Prediction;

use App\Enums\PredictionTypes;
use App\Models\Fixture;
use App\Models\Prediction;
use App\Models\Scoreboard;
use App\Models\ScoreboardPrediction;
use App\Models\User;
use App\Services\Football\DataSettings;
use App\Support\Competition\CompetitionContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class UserPredictionService
{
    public function store(Fixture $fixture, int $userId, array $data): Prediction
    {
        return DB::transaction(function () use ($fixture, $userId, $data): Prediction {
            // Acquire the per-user lock before any consistent read can pin an older InnoDB snapshot.
            $user = User::query()->lockForUpdate()->findOrFail($userId);
            $locked = Fixture::query()->lockForUpdate()->findOrFail($fixture->id);
            $context = app(CompetitionContext::class);
            $allowed = DataSettings::explicit() ? $context->configured(Fixture::query()) : $context->withoutArchive(Fixture::query());
            if (! $allowed->whereKey($locked->id)->lockForUpdate()->first()) {
                throw ValidationException::withMessages(['outcome' => 'Wedstrijd niet beschikbaar.']);
            }
            $prediction = Prediction::query()->lockForUpdate()->firstOrNew($this->predictionIdentity($locked, $userId));
            if ($prediction->exists && ($prediction->source !== PredictionTypes::User || $prediction->hasAwardedPoints())) {
                throw ValidationException::withMessages(['outcome' => 'Deze voorspelling is afgesloten.']);
            }
            if (isset($data['scoreboard_id'])) {
                $board = Scoreboard::query()->lockForUpdate()->findOrFail($data['scoreboard_id']);
                if (! $board->is_active || ! $board->users()->whereKey($userId)->lockForUpdate()->first()) {
                    throw ValidationException::withMessages(['scoreboard_id' => 'Deze groep is niet beschikbaar.']);
                }
                if ($data['is_boosted'] ?? false) {
                    $boosts = $board->scoreboardPredictions()
                        ->join('predictions', 'predictions.id', '=', 'scoreboard_predictions.prediction_id')
                        ->where('predictions.user_id', $userId)->where('scoreboard_predictions.is_boosted', true)
                        ->lockForUpdate()->pluck('scoreboard_predictions.prediction_id');
                    $existing = $prediction->exists && $boosts->contains($prediction->id);
                    $levels = ['low' => 1, 'medium' => 2, 'high' => 3];
                    if (! $board->boostedPredictionsEnabled() || (! $existing && $boosts->count() >= $board->boostedPredictionsLimit())
                        || (! $existing && ($levels[$data['confidence'] ?? ''] ?? 0) < $levels[$board->boostedConfidenceThreshold()])) {
                        throw ValidationException::withMessages(['is_boosted' => 'Deze boost is niet beschikbaar.']);
                    }
                }
            }
            $prediction->fill($this->predictionAttributes($locked, $data));
            if (! $prediction->exists) {
                $prediction->visibility = $user->preference()->lockForUpdate()->value('default_prediction_visibility') ?? 'public';
            }
            if (! $locked->acceptsPredictions()) {
                throw ValidationException::withMessages(['outcome' => 'Voorspellen is gesloten.']);
            }
            $prediction->save();
            $this->syncBoost($prediction, $data);
            if (! $locked->acceptsPredictions()) {
                throw ValidationException::withMessages(['outcome' => 'Voorspellen is gesloten.']);
            }

            return $prediction;
        }, 3);
    }

    private function syncBoost(Prediction $prediction, array $data): void
    {
        $scoreboardId = $data['scoreboard_id'] ?? null;

        if ($scoreboardId === null || ! array_key_exists('is_boosted', $data)) {
            return;
        }

        $isBoosted = (bool) ($data['is_boosted'] ?? false);

        ScoreboardPrediction::updateOrCreate(
            [
                'scoreboard_id' => (int) $scoreboardId,
                'prediction_id' => $prediction->id,
            ],
            [
                'is_boosted' => $isBoosted,
            ],
        );
    }

    private function predictionIdentity(Fixture $fixture, int $userId): array
    {
        return [
            'fixture_id' => $fixture->id,
            'user_id' => $userId,
        ];
    }

    private function predictionAttributes(Fixture $fixture, array $data): array
    {
        $homeScore = $data['home_score'] ?? null;
        $awayScore = $data['away_score'] ?? null;

        return [
            'winner_id' => $this->winnerId($fixture, $data['outcome']),
            'source' => PredictionTypes::User->value,
            'home_goals' => $homeScore,
            'away_goals' => $awayScore,
            'total_goals' => $this->totalGoals($homeScore, $awayScore),
            'confidence' => $data['confidence'] ?? null,
        ];
    }

    private function winnerId(Fixture $fixture, string $outcome): ?int
    {
        return match ($outcome) {
            'home' => $fixture->home_team_id,
            'away' => $fixture->away_team_id,
            default => null,
        };
    }

    private function totalGoals(?int $homeScore, ?int $awayScore): ?int
    {
        if ($homeScore === null || $awayScore === null) {
            return null;
        }

        return $homeScore + $awayScore;
    }
}
