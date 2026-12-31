<?php

namespace App\Services\Prediction;

use App\Models\Prediction;
use Carbon\CarbonImmutable;
use stdClass;

final class AiPublication
{
    public static function matches(Prediction|stdClass $prediction, mixed $publication, string $kickoff, array $teams): bool
    {
        if (! is_array($publication) || ($publication['version'] ?? null) !== 1
            || ($publication['content_sha256'] ?? null) !== self::fingerprint($prediction)
            || ($publication['teams'] ?? null) !== $teams
            || ($publication['kickoff'] ?? null) !== $kickoff
            || ! is_string($publication['published_at'] ?? null) || ! $prediction->created_at) {
            return false;
        }
        if (array_key_exists('rates', $publication) && (! is_array($publication['rates'])
            || count($publication['rates']) !== 2 || count(array_filter($publication['rates'], 'is_numeric')) !== 2)) {
            return false;
        }
        if ((($publication['source'] ?? null) === 'local' || isset($publication['evidence_sha256'])) && (empty($publication['model'])
            || ($publication['evidence_sha256'] ?? null) !== self::evidenceHash($publication))) {
            return false;
        }
        try {
            $published = CarbonImmutable::createFromFormat(DATE_ATOM, $publication['published_at']);

            return $published && $published->toIso8601String() === $publication['published_at']
                && $published->lt($kickoff) && CarbonImmutable::parse($prediction->created_at, 'UTC')->lt($kickoff);
        } catch (\InvalidArgumentException) {
            return false;
        }
    }

    public static function evidenceHash(array $evidence): string
    {
        unset($evidence['evidence_sha256']);
        if (isset($evidence['rates'])) {
            $evidence['rates'] = array_map(fn ($rate) => sprintf('%.10F', $rate), $evidence['rates']);
        }
        ksort($evidence);

        return hash('sha256', json_encode($evidence, JSON_THROW_ON_ERROR));
    }

    public static function fingerprint(Prediction|stdClass $prediction): string
    {
        $values = [$prediction->fixture_id, $prediction->winner_id, $prediction->advice];
        foreach (['home_goals', 'away_goals', 'home_chance', 'draw_chance', 'away_chance', 'confidence'] as $field) {
            $value = $prediction->$field;
            $values[] = is_numeric($value) ? (float) $value : $value;
        }

        return hash('sha256', json_encode($values, JSON_THROW_ON_ERROR));
    }
}
