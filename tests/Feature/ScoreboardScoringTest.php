<?php

use App\Enums\PredictionTypes;
use App\Models\Fixture;
use App\Models\League;
use App\Models\Prediction;
use App\Models\Scoreboard;
use App\Models\ScoreboardPrediction;
use App\Models\Team;
use App\Models\User;
use App\Services\Prediction\PredictionScoreService;
use App\Services\Prediction\UserPredictionScoringService;
use Carbon\CarbonImmutable;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-06-01 12:00:00'));
});
function createScoringFixture(array $overrides = []): Fixture
{
    $league = League::query()->create([
        'external_id' => random_int(1000, 9999),
        'name' => 'World Cup',
        'type' => 'Cup',
    ]);

    $homeTeam = Team::query()->create([
        'external_id' => random_int(10000, 19999),
        'name' => 'Belgium',
        'code' => 'BEL',
        'logo_url' => 'https://example.com/belgium.png',
    ]);

    $awayTeam = Team::query()->create([
        'external_id' => random_int(20000, 29999),
        'name' => 'Netherlands',
        'code' => 'NED',
        'logo_url' => 'https://example.com/netherlands.png',
    ]);

    return Fixture::query()->create([
        'external_id' => random_int(30000, 39999),
        'league_id' => $league->id,
        'home_team_id' => $homeTeam->id,
        'away_team_id' => $awayTeam->id,
        'round_name' => 'Group Stage - Matchday 1',
        'season' => 2026,
        'match_date' => '2026-06-12 20:00:00',
        'status_short' => 'FT',
        'status_long' => 'Match Finished',
        'fulltime_home_goals' => 2,
        'fulltime_away_goals' => 1,
        ...$overrides,
    ]);
}

function createScoringPrediction(Fixture $fixture, array $overrides = []): Prediction
{
    return Prediction::query()->create([
        'fixture_id' => $fixture->id,
        'user_id' => User::factory()->create()->id,
        'source' => PredictionTypes::User->value,
        'winner_id' => null,
        'home_goals' => 1,
        'away_goals' => 1,
        'total_goals' => 2,
        ...$overrides,
    ]);
}

test('a scoreboard has default scoring rules', function () {
    $scoreboard = Scoreboard::query()->create([
        'name' => 'Test League',
        'code' => 'TEST123',
    ]);

    expect($scoreboard->scoringRule('exact_score_points'))->toBe(20)
        ->and($scoreboard->scoringRule('correct_result_points'))->toBe(8)
        ->and($scoreboard->scoringRule('correct_goal_difference_points'))->toBe(4)
        ->and($scoreboard->scoringRule('correct_home_goals_points'))->toBe(3)
        ->and($scoreboard->scoringRule('correct_away_goals_points'))->toBe(3)
        ->and($scoreboard->scoringRule('boosted_predictions_enabled'))->toBe(false)
        ->and($scoreboard->scoringRule('boosted_predictions_limit'))->toBe(3)
        ->and($scoreboard->scoringRule('boosted_confidence_threshold'))->toBe('low')
        ->and($scoreboard->scoringRule('boosted_prediction_bonus_points'))->toBe(2);
});

test('an owner can update scoring rules', function () {
    $owner = User::factory()->create();
    $scoreboard = Scoreboard::query()->create([
        'name' => 'Test League',
        'code' => 'TEST123',
        'owner_id' => $owner->id,
    ]);

    $this
        ->actingAs($owner)
        ->patch(route('leagues.update', $scoreboard), [
            'name' => 'Test League',
            'description' => null,
            'visibility' => 'private',
            'is_active' => true,
            'icon' => '⚡',
            'accent_color' => 'cyan',
            'scoring_rules' => [
                'exact_score_points' => 15,
                'correct_result_points' => 7,
                'correct_goal_difference_points' => 4,
                'correct_home_goals_points' => 2,
                'correct_away_goals_points' => 2,
                'boosted_predictions_enabled' => false,
                'boosted_predictions_limit' => 3,
                'boosted_confidence_threshold' => 'medium',
                'boosted_prediction_bonus_points' => 2,
            ],
        ])
        ->assertRedirect();

    $scoreboard->refresh();

    expect($scoreboard->scoringRule('exact_score_points'))->toBe(15)
        ->and($scoreboard->scoringRule('correct_result_points'))->toBe(7);
});

test('an owner can update boosted prediction settings', function () {
    $owner = User::factory()->create();
    $scoreboard = Scoreboard::query()->create([
        'name' => 'Test League',
        'code' => 'TEST123',
        'owner_id' => $owner->id,
    ]);

    $this
        ->actingAs($owner)
        ->patch(route('leagues.update', $scoreboard), [
            'name' => 'Test League',
            'description' => null,
            'visibility' => 'private',
            'is_active' => true,
            'icon' => '⚡',
            'accent_color' => 'cyan',
            'scoring_rules' => [
                'exact_score_points' => 10,
                'correct_result_points' => 5,
                'correct_goal_difference_points' => 3,
                'correct_home_goals_points' => 1,
                'correct_away_goals_points' => 1,
                'boosted_predictions_enabled' => true,
                'boosted_predictions_limit' => 5,
                'boosted_confidence_threshold' => 'high',
                'boosted_prediction_bonus_points' => 3,
            ],
        ])
        ->assertRedirect();

    $scoreboard->refresh();

    expect($scoreboard->scoringRule('boosted_predictions_enabled'))->toBe(true)
        ->and($scoreboard->scoringRule('boosted_predictions_limit'))->toBe(5)
        ->and($scoreboard->scoringRule('boosted_confidence_threshold'))->toBe('high')
        ->and($scoreboard->scoringRule('boosted_prediction_bonus_points'))->toBe(3);
});

test('a normal member cannot update scoring or boosted settings', function () {
    $owner = User::factory()->create();
    $member = User::factory()->create();
    $scoreboard = Scoreboard::query()->create([
        'name' => 'Test League',
        'code' => 'TEST123',
        'owner_id' => $owner->id,
    ]);
    $scoreboard->users()->attach($member->id);

    $this
        ->actingAs($member)
        ->patch(route('leagues.update', $scoreboard), [
            'name' => 'Test League',
            'description' => null,
            'visibility' => 'private',
            'is_active' => true,
            'icon' => '⚡',
            'accent_color' => 'cyan',
            'scoring_rules' => [
                'exact_score_points' => 99,
                'correct_result_points' => 5,
                'correct_goal_difference_points' => 3,
                'correct_home_goals_points' => 1,
                'correct_away_goals_points' => 1,
                'boosted_predictions_enabled' => true,
                'boosted_predictions_limit' => 3,
                'boosted_confidence_threshold' => 'medium',
                'boosted_prediction_bonus_points' => 2,
            ],
        ])
        ->assertForbidden();
});

test('leaderboard points use custom group scoring rules', function () {
    $fixture = createScoringFixture();
    $scoreboard = Scoreboard::query()->create([
        'name' => 'Custom League',
        'code' => 'CUSTOM1',
        'scoring_rules' => [
            'exact_score_points' => 10,
            'correct_result_points' => 5,
            'correct_goal_difference_points' => 3,
            'correct_home_goals_points' => 1,
            'correct_away_goals_points' => 1,
        ],
    ]);
    $user = User::factory()->create();
    $scoreboard->users()->attach($user->id);

    $prediction = createScoringPrediction($fixture, [
        'user_id' => $user->id,
        'home_goals' => 2,
        'away_goals' => 1,
        'total_goals' => 3,
    ]);

    $prediction->forceFill([
        'points' => 20,
        'points_awarded_at' => now('UTC'),
    ])->save();

    $scoreboardPrediction = ScoreboardPrediction::query()
        ->where('scoreboard_id', $scoreboard->id)
        ->where('prediction_id', $prediction->id)
        ->first();

    expect($scoreboardPrediction)->not->toBeNull()
        ->and($scoreboardPrediction->points)->toBe(10);
});

test('fallback scoring works for groups without custom rules', function () {
    $fixture = createScoringFixture();
    $scoreboard = Scoreboard::query()->create([
        'name' => 'Default League',
        'code' => 'DEFAULT1',
    ]);
    $user = User::factory()->create();
    $scoreboard->users()->attach($user->id);

    $prediction = createScoringPrediction($fixture, [
        'user_id' => $user->id,
        'home_goals' => 2,
        'away_goals' => 0,
        'total_goals' => 2,
    ]);

    $prediction->forceFill([
        'points' => 11,
        'points_awarded_at' => now('UTC'),
    ])->save();

    $scoreboardPrediction = ScoreboardPrediction::query()
        ->where('scoreboard_id', $scoreboard->id)
        ->where('prediction_id', $prediction->id)
        ->first();

    expect($scoreboardPrediction)->not->toBeNull()
        ->and($scoreboardPrediction->points)->toBe(11);
});

test('boosted predictions can be enabled and disabled per leaderboard', function () {
    $scoreboard = Scoreboard::query()->create([
        'name' => 'Test League',
        'code' => 'TEST123',
        'scoring_rules' => [
            'exact_score_points' => 10,
            'correct_result_points' => 5,
            'correct_goal_difference_points' => 3,
            'correct_home_goals_points' => 1,
            'correct_away_goals_points' => 1,
            'boosted_predictions_enabled' => true,
            'boosted_predictions_limit' => 3,
            'boosted_confidence_threshold' => 'medium',
            'boosted_prediction_bonus_points' => 2,
        ],
    ]);

    expect($scoreboard->scoringRule('boosted_predictions_enabled'))->toBe(true);

    $scoreboard->update([
        'scoring_rules' => [
            'exact_score_points' => 10,
            'correct_result_points' => 5,
            'correct_goal_difference_points' => 3,
            'correct_home_goals_points' => 1,
            'correct_away_goals_points' => 1,
            'boosted_predictions_enabled' => false,
            'boosted_predictions_limit' => 3,
            'boosted_confidence_threshold' => 'medium',
            'boosted_prediction_bonus_points' => 2,
        ],
    ]);

    expect($scoreboard->fresh()->scoringRule('boosted_predictions_enabled'))->toBe(false);
});

test('user cannot exceed boosted prediction limit', function () {
    $fixture1 = createScoringFixture(['status_short' => 'NS', 'status_long' => 'Not Started']);
    $fixture2 = createScoringFixture(['status_short' => 'NS', 'status_long' => 'Not Started']);
    $scoreboard = Scoreboard::query()->create([
        'name' => 'Boost League',
        'code' => 'BOOST1',
        'scoring_rules' => [
            'exact_score_points' => 10,
            'correct_result_points' => 5,
            'correct_goal_difference_points' => 3,
            'correct_home_goals_points' => 1,
            'correct_away_goals_points' => 1,
            'boosted_predictions_enabled' => true,
            'boosted_predictions_limit' => 2,
            'boosted_confidence_threshold' => 'medium',
            'boosted_prediction_bonus_points' => 2,
        ],
    ]);
    $user = User::factory()->create();
    $scoreboard->users()->attach($user->id);

    foreach ([$fixture1, $fixture2] as $fixture) {
        $prediction = Prediction::query()->create([
            'fixture_id' => $fixture->id,
            'user_id' => $user->id,
            'source' => PredictionTypes::User->value,
            'home_goals' => 2,
            'away_goals' => 1,
            'total_goals' => 3,
        ]);

        ScoreboardPrediction::query()->create([
            'scoreboard_id' => $scoreboard->id,
            'prediction_id' => $prediction->id,
            'is_boosted' => true,
        ]);
    }

    $fixture3 = createScoringFixture(['status_short' => 'NS', 'status_long' => 'Not Started']);

    $this
        ->actingAs($user)
        ->post(route('matches.prediction.store', $fixture3), [
            'outcome' => 'home',
            'home_score' => 2,
            'away_score' => 1,
            'scoreboard_id' => $scoreboard->id,
            'is_boosted' => true,
        ])
        ->assertSessionHasErrors('is_boosted');
});

test('boosted bonus is applied when prediction is correct and confidence is above threshold', function () {
    $fixture = createScoringFixture();
    $scoreboard = Scoreboard::query()->create([
        'name' => 'Boost League',
        'code' => 'BOOST1',
        'scoring_rules' => [
            'exact_score_points' => 10,
            'correct_result_points' => 5,
            'correct_goal_difference_points' => 3,
            'correct_home_goals_points' => 1,
            'correct_away_goals_points' => 1,
            'boosted_predictions_enabled' => true,
            'boosted_predictions_limit' => 3,
            'boosted_confidence_threshold' => 'medium',
            'boosted_prediction_bonus_points' => 4,
        ],
    ]);
    $user = User::factory()->create();
    $scoreboard->users()->attach($user->id);

    $prediction = createScoringPrediction($fixture, [
        'user_id' => $user->id,
        'home_goals' => 2,
        'away_goals' => 1,
        'total_goals' => 3,
        'confidence' => 'high',
    ]);

    ScoreboardPrediction::query()->create([
        'scoreboard_id' => $scoreboard->id,
        'prediction_id' => $prediction->id,
        'is_boosted' => true,
    ]);

    $prediction->forceFill([
        'points' => 20,
        'points_awarded_at' => now('UTC'),
    ])->save();

    $scoreboardPrediction = ScoreboardPrediction::query()
        ->where('scoreboard_id', $scoreboard->id)
        ->where('prediction_id', $prediction->id)
        ->first();

    expect($scoreboardPrediction->points)->toBe(14); // exact 10 + bonus 4
});

test('boosted bonus is not applied to wrong predictions', function () {
    $fixture = createScoringFixture();
    $scoreboard = Scoreboard::query()->create([
        'name' => 'Boost League',
        'code' => 'BOOST1',
        'scoring_rules' => [
            'exact_score_points' => 10,
            'correct_result_points' => 5,
            'correct_goal_difference_points' => 3,
            'correct_home_goals_points' => 1,
            'correct_away_goals_points' => 1,
            'boosted_predictions_enabled' => true,
            'boosted_predictions_limit' => 3,
            'boosted_confidence_threshold' => 'medium',
            'boosted_prediction_bonus_points' => 4,
        ],
    ]);
    $user = User::factory()->create();
    $scoreboard->users()->attach($user->id);

    $prediction = createScoringPrediction($fixture, [
        'user_id' => $user->id,
        'home_goals' => 0,
        'away_goals' => 2,
        'total_goals' => 2,
        'confidence' => 'high',
    ]);

    ScoreboardPrediction::query()->create([
        'scoreboard_id' => $scoreboard->id,
        'prediction_id' => $prediction->id,
        'is_boosted' => true,
    ]);

    $prediction->forceFill([
        'points' => 0,
        'points_awarded_at' => now('UTC'),
    ])->save();

    $scoreboardPrediction = ScoreboardPrediction::query()
        ->where('scoreboard_id', $scoreboard->id)
        ->where('prediction_id', $prediction->id)
        ->first();

    expect($scoreboardPrediction->points)->toBe(0);
});

test('boosted bonus is not applied when confidence is below threshold', function () {
    $fixture = createScoringFixture();
    $scoreboard = Scoreboard::query()->create([
        'name' => 'Boost League',
        'code' => 'BOOST1',
        'scoring_rules' => [
            'exact_score_points' => 10,
            'correct_result_points' => 5,
            'correct_goal_difference_points' => 3,
            'correct_home_goals_points' => 1,
            'correct_away_goals_points' => 1,
            'boosted_predictions_enabled' => true,
            'boosted_predictions_limit' => 3,
            'boosted_confidence_threshold' => 'medium',
            'boosted_prediction_bonus_points' => 4,
        ],
    ]);
    $user = User::factory()->create();
    $scoreboard->users()->attach($user->id);

    $prediction = createScoringPrediction($fixture, [
        'user_id' => $user->id,
        'home_goals' => 2,
        'away_goals' => 1,
        'total_goals' => 3,
        'confidence' => 'low',
    ]);

    ScoreboardPrediction::query()->create([
        'scoreboard_id' => $scoreboard->id,
        'prediction_id' => $prediction->id,
        'is_boosted' => true,
    ]);

    $prediction->forceFill([
        'points' => 20,
        'points_awarded_at' => now('UTC'),
    ])->save();

    $scoreboardPrediction = ScoreboardPrediction::query()
        ->where('scoreboard_id', $scoreboard->id)
        ->where('prediction_id', $prediction->id)
        ->first();

    expect($scoreboardPrediction->points)->toBe(10); // exact 10, no bonus
});

test('boosted bonus is not applied when prediction is not marked as boosted', function () {
    $fixture = createScoringFixture();
    $scoreboard = Scoreboard::query()->create([
        'name' => 'Boost League',
        'code' => 'BOOST1',
        'scoring_rules' => [
            'exact_score_points' => 10,
            'correct_result_points' => 5,
            'correct_goal_difference_points' => 3,
            'correct_home_goals_points' => 1,
            'correct_away_goals_points' => 1,
            'boosted_predictions_enabled' => true,
            'boosted_predictions_limit' => 3,
            'boosted_confidence_threshold' => 'medium',
            'boosted_prediction_bonus_points' => 4,
        ],
    ]);
    $user = User::factory()->create();
    $scoreboard->users()->attach($user->id);

    $prediction = createScoringPrediction($fixture, [
        'user_id' => $user->id,
        'home_goals' => 2,
        'away_goals' => 1,
        'total_goals' => 3,
        'confidence' => 'high',
    ]);

    ScoreboardPrediction::query()->create([
        'scoreboard_id' => $scoreboard->id,
        'prediction_id' => $prediction->id,
        'is_boosted' => false,
    ]);

    $prediction->forceFill([
        'points' => 20,
        'points_awarded_at' => now('UTC'),
    ])->save();

    $scoreboardPrediction = ScoreboardPrediction::query()
        ->where('scoreboard_id', $scoreboard->id)
        ->where('prediction_id', $prediction->id)
        ->first();

    expect($scoreboardPrediction->points)->toBe(10); // exact 10, no bonus
});

test('boosted bonus is not applied when boosted predictions are disabled', function () {
    $fixture = createScoringFixture();
    $scoreboard = Scoreboard::query()->create([
        'name' => 'Boost League',
        'code' => 'BOOST1',
        'scoring_rules' => [
            'exact_score_points' => 10,
            'correct_result_points' => 5,
            'correct_goal_difference_points' => 3,
            'correct_home_goals_points' => 1,
            'correct_away_goals_points' => 1,
            'boosted_predictions_enabled' => false,
            'boosted_predictions_limit' => 3,
            'boosted_confidence_threshold' => 'medium',
            'boosted_prediction_bonus_points' => 4,
        ],
    ]);
    $user = User::factory()->create();
    $scoreboard->users()->attach($user->id);

    $prediction = createScoringPrediction($fixture, [
        'user_id' => $user->id,
        'home_goals' => 2,
        'away_goals' => 1,
        'total_goals' => 3,
        'confidence' => 'high',
    ]);

    ScoreboardPrediction::query()->create([
        'scoreboard_id' => $scoreboard->id,
        'prediction_id' => $prediction->id,
        'is_boosted' => true,
    ]);

    $prediction->forceFill([
        'points' => 20,
        'points_awarded_at' => now('UTC'),
    ])->save();

    $scoreboardPrediction = ScoreboardPrediction::query()
        ->where('scoreboard_id', $scoreboard->id)
        ->where('prediction_id', $prediction->id)
        ->first();

    expect($scoreboardPrediction->points)->toBe(10); // exact 10, no bonus
});

test('prediction score service supports custom scoring rules', function () {
    $service = new PredictionScoreService;

    $rules = [
        'exact_score_points' => 10,
        'correct_result_points' => 5,
        'correct_goal_difference_points' => 3,
        'correct_home_goals_points' => 1,
        'correct_away_goals_points' => 1,
    ];

    $exact = $service->calculateWithRules(2, 1, 2, 1, $rules);
    expect($exact)->toBe(10);

    $partial = $service->calculateWithRules(3, 1, 2, 1, $rules);
    expect($partial)->toBe(6); // outcome(5) + away(1) = 6

    $partial2 = $service->calculateWithRules(2, 0, 2, 1, $rules);
    expect($partial2)->toBe(6); // outcome(5) + home(1) = 6
});

test('user prediction service stores boost status for a scoreboard', function () {
    $user = User::factory()->create();
    $fixture = createScoringFixture(['status_short' => 'NS', 'status_long' => 'Not Started']);
    $scoreboard = Scoreboard::query()->create([
        'name' => 'Boost League',
        'code' => 'BOOST1',
        'scoring_rules' => [
            'exact_score_points' => 10,
            'correct_result_points' => 5,
            'correct_goal_difference_points' => 3,
            'correct_home_goals_points' => 1,
            'correct_away_goals_points' => 1,
            'boosted_predictions_enabled' => true,
            'boosted_predictions_limit' => 3,
            'boosted_confidence_threshold' => 'medium',
            'boosted_prediction_bonus_points' => 2,
        ],
    ]);
    $scoreboard->users()->attach($user->id);

    $this
        ->actingAs($user)
        ->post(route('matches.prediction.store', $fixture), [
            'outcome' => 'home',
            'confidence' => 'medium',
            'home_score' => 2,
            'away_score' => 1,
            'scoreboard_id' => $scoreboard->id,
            'is_boosted' => true,
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $prediction = Prediction::query()
        ->where('fixture_id', $fixture->id)
        ->where('user_id', $user->id)
        ->first();

    expect($prediction)->not->toBeNull();

    $scoreboardPrediction = ScoreboardPrediction::query()
        ->where('scoreboard_id', $scoreboard->id)
        ->where('prediction_id', $prediction->id)
        ->first();

    expect($scoreboardPrediction)->not->toBeNull()
        ->and($scoreboardPrediction->is_boosted)->toBe(true);
});

test('editing a prediction preserves existing boost status', function () {
    $user = User::factory()->create();
    $fixture = createScoringFixture(['status_short' => 'NS', 'status_long' => 'Not Started']);
    $scoreboard = Scoreboard::query()->create([
        'name' => 'Boost League',
        'code' => 'BOOST1',
        'scoring_rules' => [
            'exact_score_points' => 10,
            'correct_result_points' => 5,
            'correct_goal_difference_points' => 3,
            'correct_home_goals_points' => 1,
            'correct_away_goals_points' => 1,
            'boosted_predictions_enabled' => true,
            'boosted_predictions_limit' => 3,
            'boosted_confidence_threshold' => 'medium',
            'boosted_prediction_bonus_points' => 2,
        ],
    ]);
    $scoreboard->users()->attach($user->id);

    $prediction = Prediction::query()->create([
        'fixture_id' => $fixture->id,
        'user_id' => $user->id,
        'source' => PredictionTypes::User->value,
        'home_goals' => 1,
        'away_goals' => 1,
        'total_goals' => 2,
    ]);

    ScoreboardPrediction::query()->create([
        'scoreboard_id' => $scoreboard->id,
        'prediction_id' => $prediction->id,
        'is_boosted' => true,
    ]);

    $this
        ->actingAs($user)
        ->post(route('matches.prediction.store', $fixture), [
            'outcome' => 'home',
            'home_score' => 2,
            'away_score' => 1,
            'scoreboard_id' => $scoreboard->id,
            'is_boosted' => true,
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $scoreboardPrediction = ScoreboardPrediction::query()
        ->where('scoreboard_id', $scoreboard->id)
        ->where('prediction_id', $prediction->id)
        ->first();

    expect($scoreboardPrediction->is_boosted)->toBe(true);
});

test('user can unboost a prediction', function () {
    $user = User::factory()->create();
    $fixture = createScoringFixture(['status_short' => 'NS', 'status_long' => 'Not Started']);
    $scoreboard = Scoreboard::query()->create([
        'name' => 'Boost League',
        'code' => 'BOOST1',
    ]);
    $scoreboard->users()->attach($user->id);

    $prediction = Prediction::query()->create([
        'fixture_id' => $fixture->id,
        'user_id' => $user->id,
        'source' => PredictionTypes::User->value,
        'home_goals' => 1,
        'away_goals' => 1,
        'total_goals' => 2,
    ]);

    ScoreboardPrediction::query()->create([
        'scoreboard_id' => $scoreboard->id,
        'prediction_id' => $prediction->id,
        'is_boosted' => true,
    ]);

    $this
        ->actingAs($user)
        ->post(route('matches.prediction.store', $fixture), [
            'outcome' => 'home',
            'home_score' => 2,
            'away_score' => 1,
            'scoreboard_id' => $scoreboard->id,
            'is_boosted' => false,
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $updatedPrediction = Prediction::query()
        ->where('fixture_id', $fixture->id)
        ->where('user_id', $user->id)
        ->first();

    expect($updatedPrediction->id)->toBe($prediction->id);

    $scoreboardPrediction = ScoreboardPrediction::query()
        ->where('scoreboard_id', $scoreboard->id)
        ->where('prediction_id', $prediction->id)
        ->first();

    expect($scoreboardPrediction->is_boosted)->toBe(false);
});

test('outcome only never manufactures a perfect nil draw and repairs frozen awards once', function (bool $draw) {
    $fixture = createScoringFixture(['fulltime_home_goals' => 0, 'fulltime_away_goals' => 0]);
    $pick = createScoringPrediction($fixture, ['winner_id' => $draw ? null : $fixture->home_team_id, 'home_goals' => null, 'away_goals' => null, 'confidence' => 'high']);
    $board = Scoreboard::create(['name' => 'Frozen', 'code' => 'FROZEN', 'scoring_rules' => ['correct_result_points' => 7, 'boosted_predictions_enabled' => true]]);
    $board->users()->attach($pick->user_id);
    $record = $board->scoreboardPredictions()->create(['prediction_id' => $pick->id, 'is_boosted' => true]);
    $service = app(UserPredictionScoringService::class);
    expect($service->previewPoints($fixture, $pick))->toBe($draw ? 8 : 0);
    $service->scoreFixture($fixture);
    expect($pick->fresh()->points)->toBe($draw ? 8 : 0)->and($record->fresh()->points)->toBe($draw ? 9 : 0)
        ->and($board->rankedUsers()->first()->perfect_predictions_count)->toBe(0);
    $record->delete();
    $board->update(['scoring_rules' => ['correct_result_points' => 1]]);
    expect($service->repairMissingAwards())->toBe(1)->and($service->repairMissingAwards())->toBe(0)
        ->and($board->scoreboardPredictions()->sole()->points)->toBe($draw ? 9 : 0);
})->with([true, false]);

test('a group write failure rolls back global awards and retry succeeds', function () {
    $game = createScoringFixture();
    $pick = createScoringPrediction($game);
    $board = Scoreboard::create(['name' => 'Atomic', 'code' => 'ATOMIC']);
    $board->users()->attach($pick->user_id);
    $fail = true;
    ScoreboardPrediction::creating(function () use (&$fail) {
        if ($fail) {
            $fail = false;
            throw new RuntimeException('interrupted');
        }
    });
    $service = app(UserPredictionScoringService::class);
    expect(fn () => $service->scoreFixture($game))->toThrow(RuntimeException::class, 'interrupted');
    expect($pick->fresh()->points_awarded_at)->toBeNull()->and($service->scoreFixture($game)['scored'])->toBe(1)
        ->and($board->scoreboardPredictions()->count())->toBe(1);
});

test('rejects a partial score including zero', function () {
    $game = createScoringFixture(['status_short' => 'NS']);
    $this->actingAs(User::factory()->create())->post(route('matches.prediction.store', $game), ['outcome' => 'home', 'away_score' => 0])->assertSessionHasErrors('home_score');
    expect($game->predictions()->count())->toBe(0);
});

test('v2 uses frozen exactness and awards only memberships before kickoff', function () {
    $game = createScoringFixture();
    $pick = createScoringPrediction($game, ['home_goals' => 2, 'away_goals' => 1]);
    $board = Scoreboard::create(['name' => 'Early', 'code' => 'EARLY']);
    $late = Scoreboard::create(['name' => 'Late', 'code' => 'LATE']);
    $board->users()->attach($pick->user_id, ['joined_at' => '2026-06-12 17:59:59']);
    $late->users()->attach($pick->user_id, ['joined_at' => '2026-06-12 18:00:00']);
    app(UserPredictionScoringService::class)->scoreFixture($game);
    $game->update(['fulltime_home_goals' => 3]);
    expect($board->rankedUsers()->sole()->perfect_predictions_count)->toBe(1)
        ->and($late->rankedUsers()->sole()->predictions_count)->toBe(0)
        ->and($pick->fresh()->points)->toBe(20);
});

test('comparison reports changed positions without modifying legacy rules or awards', function () {
    $board = Scoreboard::create(['name' => 'Legacy', 'code' => 'OLDRANK']);
    $board->forceFill(['ranking_version' => 1])->save();
    $pick = createScoringPrediction(createScoringFixture());
    $board->users()->attach([$pick->user_id, User::factory()->create()->id]);
    $this->artisan('predictions:compare-rankings', ['--board' => (string) $board->id])->expectsOutput("Groep {$board->id} | gewijzigde posities 1")->assertSuccessful();
    expect($board->fresh()->ranking_version)->toBe(1)->and($pick->fresh()->points_awarded_at)->toBeNull()->and($board->scoreboardPredictions()->count())->toBe(0);
});
