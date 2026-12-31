<?php

namespace App\Services\MachineLearning;

use App\Services\Football\CompetitionConfig;
use Carbon\CarbonImmutable;
use Illuminate\Database\DatabaseManager;
use Illuminate\Filesystem\Filesystem;
use RuntimeException;

class FixtureDatasetExporter
{
    public function __construct(
        private readonly DatabaseManager $database,
        private readonly HistoricalManifest $manifest, private readonly HistoricalDataImporter $importer, private readonly Filesystem $files,
    ) {}

    public function export(string $kickoffTimezone, array $historical = []): string
    {
        return $this->database->transaction(fn () => $this->writeDataset($kickoffTimezone, $historical));
    }

    private function writeDataset(string $kickoffTimezone, array $historical): string
    {
        $query = $this->database->table('fixtures');
        $provenance = [];
        if ($historical) {
            if ($kickoffTimezone !== 'Europe/Brussels' || in_array('', $historical, true)) {
                throw new RuntimeException('Historical exports require explicit pairs and Europe/Brussels.');
            }
            $ids = [];
            foreach (CompetitionConfig::configured(implode(',', $historical)) as $pair) {
                $this->manifest->assertOffline($pair);
                $batch = $this->importer->latest($pair) ?? throw new RuntimeException('No snapshot for '.$pair->key());
                $selected = $this->manifest->verifiedIds($pair, $batch);
                $provenance[] = $batch->except(['payload']) + ['fixture_ids' => $selected];
                $ids = array_merge($ids, $selected);
            }
            $query->whereIntegerInRaw('id', $ids);
        } elseif ($this->database->getSchemaBuilder()->hasTable('ml_import_batches')) {
            $query->whereNotExists(fn ($q) => $q->selectRaw('1')->from('ml_import_batches as b')
                ->join('leagues as l', 'l.external_id', '=', 'b.provider_league_id')
                ->whereColumn('l.id', 'fixtures.league_id')->whereColumn('b.season', 'fixtures.season'));
        }
        $excluded = $this->database->table('fixtures')->count() - (clone $query)->count();
        $directory = storage_path('app/private/ml');
        $this->files->ensureDirectoryExists($directory, 0700);
        $path = $directory.'/fixtures-'.CarbonImmutable::now('UTC')->format('Ymd-His-u').'.jsonl';
        $stream = fopen($path, 'xb');

        if ($stream === false) {
            throw new RuntimeException('Cannot create ML export.');
        }

        try {
            $this->write($stream, [
                'schema_version' => 1, 'selection' => $historical ? 'verified-historical' : 'exclude-import-pairs', 'batches' => array_column($provenance, 'id'),
                'exported_at' => CarbonImmutable::now('UTC')->toIso8601String(),
                'kickoff_timezone' => $kickoffTimezone,
                'availability_policy' => 'latest-recorded-state-v1',
            ]);

            $fixtures = $query->select([
                'id', 'external_id', 'league_id', 'season', 'home_team_id', 'away_team_id',
                'match_date', 'status_short', 'fulltime_home_goals', 'fulltime_away_goals',
                'created_at', 'updated_at', 'fixture_basics_synced_at',
            ])->orderBy('match_date')->orderBy('id')->cursor();

            $count = 0;
            $hash = hash_init('sha256');
            $teams = $leagues = $seasons = $seen = [];
            $first = $last = null;

            foreach ($fixtures as $fixture) {
                $row = (array) $fixture;
                $row['kickoff'] = CarbonImmutable::parse($fixture->match_date, $kickoffTimezone)
                    ->utc()->toIso8601String();
                unset($row['match_date']);
                if ($fixture->external_id !== null && isset($seen[$fixture->external_id])) {
                    throw new RuntimeException('Duplicate provider fixture ID; export aborted.');
                }
                $seen[$fixture->external_id] = true;
                if ($last !== null && $row['kickoff'] < $last) {
                    throw new RuntimeException('Nonchronological UTC kickoffs; verify storage timezone.');
                }
                $first ??= $row['kickoff'];
                $last = $row['kickoff'];
                $teams[$fixture->home_team_id] = $teams[$fixture->away_team_id] = true;
                $leagues[$fixture->league_id] = $seasons[$fixture->season] = true;

                foreach (['created_at', 'updated_at', 'fixture_basics_synced_at'] as $field) {
                    $row[$field] = $row[$field] === null ? null
                        : CarbonImmutable::parse($row[$field], 'UTC')->toIso8601String();
                }

                $this->write($stream, $row);
                hash_update($hash, json_encode($row, JSON_THROW_ON_ERROR)."\n");
                $count++;
            }

            $this->write($stream, ['export_complete' => true, 'row_count' => $count]);
            fflush($stream);
            $summary = ['fixtures' => $count, 'leagues' => count($leagues), 'seasons' => count($seasons), 'teams' => count($teams),
                'first_kickoff' => $first, 'last_kickoff' => $last, 'dataset_rows_sha256' => hash_final($hash),
                'sha256' => hash_file('sha256', $path), 'bytes' => filesize($path),
                'fingerprint_contract' => 'sha256 of chronological JSON rows plus LF, excludes header/footer',
                'provenance' => $provenance, 'excluded_fixtures' => $excluded, 'exclusion_reason' => $historical ? 'outside_selected_snapshots' : 'reserved_import_pairs', 'season_completeness' => 'unknown_without_trusted_expected_schedule',
            ];
            $metadata = json_encode($summary, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR);
            if ($this->files->put($path.'.summary.json', $metadata) !== strlen($metadata)) {
                throw new RuntimeException('Incomplete export manifest.');
            }
        } finally {
            fclose($stream);
        }

        return $path;
    }

    /** @param resource $stream */
    private function write($stream, array $row): void
    {
        $line = json_encode($row, JSON_THROW_ON_ERROR).PHP_EOL;

        if (fwrite($stream, $line) !== strlen($line)) {
            throw new RuntimeException('Cannot complete ML export.');
        }
    }
}
