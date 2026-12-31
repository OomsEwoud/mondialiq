<?php

namespace App\Services\MachineLearning;

use App\Models\Fixture;
use App\Models\MlImportBatch;
use App\Services\Football\CompetitionConfig;
use App\Support\Competition\CompetitionContext;
use Carbon\CarbonImmutable;
use RuntimeException;

final class HistoricalManifest
{
    public function __construct(private readonly HistoricalFixtureContract $contract) {}

    public function assertOffline(CompetitionConfig $pair): void
    {
        if ($pair->season === app(CompetitionContext::class)->season() || in_array($pair, CompetitionConfig::configured())) {
            throw new RuntimeException('Historical selection overlaps active competition '.$pair->key());
        }
    }

    /** @return list<int> */
    public function verifiedIds(CompetitionConfig $pair, MlImportBatch $batch): array
    {
        $rows = $batch->payload;
        if (! $batch->completed_at || $batch->next_index !== count($rows)
            || ! hash_equals($batch->payload_sha256, $this->contract->checksum($rows))) {
            throw new RuntimeException('Incomplete or damaged snapshot '.$pair->key());
        }
        $this->contract->validate($rows, $pair);
        $fixtures = $pair->constrain(Fixture::query())->with(['homeTeam:id,external_id', 'awayTeam:id,external_id'])
            ->whereIn('external_id', array_column(array_column($rows, 'fixture'), 'id'))->get()->keyBy('external_id');
        foreach ($rows as $row) {
            $id = $row['fixture']['id'];
            $game = $fixtures->get($id);
            if (! $game || $game->homeTeam?->external_id != $row['teams']['home']['id']
                || $game->awayTeam?->external_id != $row['teams']['away']['id']
                || $game->status_short !== $row['fixture']['status']['short']
                || CarbonImmutable::parse($game->kickoffAt())->timestamp !== $row['fixture']['timestamp']
                || $game->fulltime_home_goals !== data_get($row, 'score.fulltime.home')
                || $game->fulltime_away_goals !== data_get($row, 'score.fulltime.away')) {
                throw new RuntimeException('Snapshot mismatch for fixture '.$id);
            }
        }

        return $fixtures->pluck('id')->all();
    }
}
