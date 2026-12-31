<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'name',
    'description',
    'icon',
    'accent_color',
    'code',
    'owner_id',
    'reward_title',
    'reward_description',
    'visibility',
    'is_active',
    'scoring_rules',
])]
class Scoreboard extends Model
{
    protected $attributes = ['ranking_version' => 2];

    protected function casts(): array
    {
        return [
            'ranking_version' => 'integer',
            'is_active' => 'boolean',
            'scoring_rules' => 'array',
        ];
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'users_has_scoreboards')
            ->withPivot(['role', 'joined_at'])
            ->withTimestamps();
    }

    public function rankedUsers(): BelongsToMany
    {
        $exactScorePoints = (int) ($this->scoring_rules['exact_score_points'] ?? 10);

        return $this->users()
            ->select(['users.id', 'users.name', 'users.avatar', 'users.is_system_user'])
            ->withSum([
                'scoreboardPredictions as predictions_sum_points' => fn (Builder $query) => $query
                    ->where('scoreboard_predictions.scoreboard_id', $this->id)
                    ->whereNotNull('scoreboard_predictions.points_awarded_at'),
            ], 'scoreboard_predictions.points')
            ->when($this->ranking_version === 2,
                fn ($query) => $query->withCount(['scoreboardPredictions as predictions_count' => fn ($q) => $q
                    ->where('scoreboard_predictions.scoreboard_id', $this->id)
                    ->whereNotNull('scoreboard_predictions.points_awarded_at')]),
                fn ($query) => $query->withCount('predictions'))
            ->withCount([
                'scoreboardPredictions as scoring_predictions_count' => fn (Builder $query) => $query
                    ->where('scoreboard_predictions.scoreboard_id', $this->id)
                    ->whereNotNull('scoreboard_predictions.points_awarded_at'),
                'scoreboardPredictions as perfect_predictions_count' => fn (Builder $query) => $query
                    ->where('scoreboard_predictions.scoreboard_id', $this->id)
                    ->whereNotNull('scoreboard_predictions.points_awarded_at')
                    ->when($this->ranking_version === 2,
                        fn ($q) => $q->where('predictions.award_snapshot->global->exactScore', true),
                        fn ($q) => $q->where('scoreboard_predictions.points', '>=', $exactScorePoints)),
            ])
            ->withMax('predictions', 'updated_at')
            ->orderByDesc('predictions_sum_points')
            ->orderByDesc('predictions_count')
            ->orderBy('users.name');
    }

    public function scoreboardPredictions(): HasMany
    {
        return $this->hasMany(ScoreboardPrediction::class);
    }

    public function scoringRule(string $key, mixed $default = null): mixed
    {
        return $this->effectiveRules()[$key] ?? $default;
    }

    public function effectiveRules(): array
    {
        return array_replace([
            'exact_score_points' => 20,
            'correct_result_points' => 8,
            'correct_goal_difference_points' => 4,
            'correct_home_goals_points' => 3,
            'correct_away_goals_points' => 3,
            'boosted_predictions_enabled' => false,
            'boosted_predictions_limit' => 3,
            'boosted_confidence_threshold' => 'low',
            'boosted_prediction_bonus_points' => 2,
        ], $this->scoring_rules ?? []);
    }

    public function boostedPredictionsEnabled(): bool
    {
        return (bool) $this->scoringRule('boosted_predictions_enabled', false);
    }

    public function boostedPredictionsLimit(): int
    {
        return (int) $this->scoringRule('boosted_predictions_limit', 3);
    }

    public function boostedConfidenceThreshold(): string
    {
        $threshold = $this->scoringRule('boosted_confidence_threshold', 'low');

        return is_string($threshold) ? $threshold : (string) $threshold;
    }

    public function usedBoostsFor(User $user): int
    {
        return $this->scoreboardPredictions()
            ->where('is_boosted', true)
            ->whereHas('prediction', fn ($q) => $q->where('user_id', $user->id))
            ->count();
    }

    public function remainingBoostsFor(User $user): int
    {
        if (! $this->boostedPredictionsEnabled()) {
            return 0;
        }

        return max(0, $this->boostedPredictionsLimit() - $this->usedBoostsFor($user));
    }
}
