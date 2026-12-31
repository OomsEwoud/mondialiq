<?php

namespace App\Services\Prediction;

use App\Enums\PredictionTypes;
use App\Models\Fixture;
use App\Models\Prediction;
use App\Models\User;
use App\Support\Competition\CompetitionContext;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class AiPredictionService
{
    private const MODEL = 'gpt-5.4-mini';

    public function __construct(
        private readonly AiPredictionPromptBuilder $promptBuilder,
        private readonly OpenAiResponseClient $openAi,
        private readonly AiPredictionPayloadValidator $payloadValidator,
    ) {}

    public function predict(Fixture $fixture): Prediction
    {
        $fixture->refresh();
        if (! app(CompetitionContext::class)->withoutArchive(Fixture::query())->whereKey($fixture->id)->exists()) {
            throw new RuntimeException('Archiefwedstrijd uitgesloten.');
        }
        if (! $fixture->acceptsPredictions()) {
            throw new RuntimeException('AI-publicatie gesloten.');
        }
        if ($existing = $fixture->predictions()->where('source', 'ai')->oldest('id')->first()) {
            return $existing;
        }
        $fixture->loadMissing(['homeTeam:id,name', 'awayTeam:id,name']);

        $parameters = $this->openAiParameters($fixture);
        $response = $this->openAi->create($parameters);

        $prediction = $this->decodePrediction($response->outputText);

        $validatedPrediction = $this->payloadValidator->validateAiPredictionPayload(
            $fixture,
            $prediction,
        );

        return $this->publish($fixture, $validatedPrediction, [
            'source' => 'openai', 'model' => self::MODEL,
            'prompt_sha256' => hash('sha256', $parameters['instructions']),
            'input_sha256' => hash('sha256', $parameters['input']),
        ]);
    }

    public function predictLocally(Fixture $fixture, LocalPoisson $model): Prediction
    {
        if (! $fixture->acceptsPredictions()) {
            throw new RuntimeException('AI-publicatie gesloten.');
        }
        [$prediction,$evidence] = $model->forecast($fixture);

        return $this->publish($fixture, $prediction, $evidence);
    }

    private function publish(Fixture $fixture, array $validatedPrediction, array $evidence): Prediction
    {
        return DB::transaction(function () use ($fixture, $validatedPrediction, $evidence): Prediction {
            $locked = Fixture::lockForUpdate()->findOrFail($fixture->id);
            if (($evidence['source'] === 'local' && $locked->updated_at?->ne($fixture->updated_at)) || $locked->only(['league_id', 'season', 'home_team_id', 'away_team_id']) !== $fixture->only(['league_id', 'season', 'home_team_id', 'away_team_id'])
                || $locked->kickoffAt() !== $fixture->kickoffAt() || ! $locked->acceptsPredictions()) {
                throw new RuntimeException('Aftrap of wedstrijd gewijzigd tijdens AI-generatie.');
            }
            if ($existing = $locked->predictions()->where('source', 'ai')->oldest('id')->lockForUpdate()->first()) {
                return $existing;
            }
            $record = new Prediction([...$this->predictionIdentity($locked), ...$this->predictionAttributes($locked, $validatedPrediction)]);
            $record->ai_publication = [
                'version' => 1, 'content_sha256' => AiPublication::fingerprint($record), ...$evidence,
                'published_at' => now('UTC')->toIso8601String(), 'kickoff' => $locked->kickoffAt(),
                'teams' => [$locked->home_team_id, $locked->away_team_id],
            ];
            $record->ai_publication = [...$record->ai_publication, 'evidence_sha256' => AiPublication::evidenceHash($record->ai_publication)];
            $record->save();
            if (! $locked->acceptsPredictions()) {
                throw new RuntimeException('AI-publicatie buiten de deadline.');
            }

            return $record;
        }, 3);
    }

    private function openAiParameters(Fixture $fixture): array
    {
        return [
            'model' => self::MODEL,
            'instructions' => $this->promptBuilder->instructions(),
            'input' => $this->promptBuilder->context($fixture),
        ];
    }

    private function predictionIdentity(Fixture $fixture): array
    {
        $aiUser = User::aiUser();

        return [
            'fixture_id' => $fixture->id,
            'user_id' => $aiUser?->id,
            'source' => PredictionTypes::Ai->value,
        ];
    }

    private function decodePrediction(?string $outputText): array
    {
        if (blank($outputText)) {
            throw new RuntimeException('OpenAI response bevat geen prediction output.');
        }

        try {
            $prediction = json_decode($this->cleanJson($outputText), true, flags: JSON_THROW_ON_ERROR);
        } catch (\JsonException $exception) {
            throw new RuntimeException("OpenAI response bevat geen geldige JSON: {$exception->getMessage()}", previous: $exception);
        }

        if (! is_array($prediction)) {
            throw new RuntimeException('OpenAI response JSON bevat geen prediction object.');
        }

        return $prediction;
    }

    private function cleanJson(string $outputText): string
    {
        $cleanedOutputText = trim($outputText);

        if (! str_starts_with($cleanedOutputText, '```')) {
            return $cleanedOutputText;
        }

        $cleanedOutputText = preg_replace('/^```(?:json)?\s*/', '', $cleanedOutputText) ?? $cleanedOutputText;

        return trim(preg_replace('/\s*```$/', '', $cleanedOutputText) ?? $cleanedOutputText);
    }

    private function predictionAttributes(Fixture $fixture, array $prediction): array
    {
        $homeGoals = $this->numericOrNull(Arr::get($prediction, 'predicted_home_score'));
        $awayGoals = $this->numericOrNull(Arr::get($prediction, 'predicted_away_score'));

        return [
            'winner_id' => $this->winnerId($fixture, Arr::get($prediction, 'predicted_outcome')),
            'home_chance' => $this->percentage(Arr::get($prediction, 'home_chance')),
            'draw_chance' => $this->percentage(Arr::get($prediction, 'draw_chance')),
            'away_chance' => $this->percentage(Arr::get($prediction, 'away_chance')),
            'confidence' => $this->percentage(Arr::get($prediction, 'confidence')),
            'home_goals' => $homeGoals,
            'away_goals' => $awayGoals,
            'total_goals' => $this->totalGoals($homeGoals, $awayGoals),
            'advice' => $this->advice($prediction),
        ];
    }

    private function winnerId(Fixture $fixture, mixed $predictedOutcome): ?int
    {
        return match ($predictedOutcome) {
            'home', 'home_or_draw' => $fixture->home_team_id,
            'away', 'away_or_draw' => $fixture->away_team_id,
            default => null,
        };
    }

    private function percentage(mixed $value): ?float
    {
        if (! is_numeric($value)) {
            return null;
        }

        return max(0, min(100, round((float) $value, 2)));
    }

    private function numericOrNull(mixed $value): ?float
    {
        if (! is_numeric($value)) {
            return null;
        }

        return (float) $value;
    }

    private function totalGoals(?float $homeGoals, ?float $awayGoals): ?float
    {
        if ($homeGoals === null || $awayGoals === null) {
            return null;
        }

        return $homeGoals + $awayGoals;
    }

    private function advice(array $prediction): string
    {
        $outcome = Arr::get($prediction, 'predicted_outcome', 'unknown');
        $explanation = Arr::get($prediction, 'explanation', 'No explanation provided.');

        return "AI outcome: {$outcome}. {$explanation}";
    }
}
