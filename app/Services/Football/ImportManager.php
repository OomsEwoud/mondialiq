<?php

namespace App\Services\Football;

use App\Jobs\RunFootballImport;
use App\Models\League;
use App\Services\Apis\FootballApiBudget;
use App\Services\MachineLearning\HistoricalDataImporter;
use App\Services\MachineLearning\HistoricalManifest;
use Illuminate\Support\Facades\DB;

final class ImportManager
{
    public function plan(string $key, array $types): array
    {
        if (! in_array($key, DataSettings::get()['history'] ?? [], true) || ! in_array('results', $types, true) || array_diff($types, ['results', 'statistics', 'players'])) {
            DataSettings::invalid();
        }
        $p = CompetitionConfig::configured($key)[0];
        app(HistoricalManifest::class)->assertOffline($p);
        foreach (array_diff($types, ['results']) as $type) {
            if (data_get(json_decode(DataSettings::metadata($p)?->coverage ?? '{}', true), DataSettings::COVERAGE[$type]) !== true) {
                DataSettings::invalid();
            }
        }
        $b = app(HistoricalDataImporter::class)->latest($p);
        $total = $b ? count(array_filter($b->payload, fn ($row) => in_array(data_get($row, 'fixture.status.short'), ['FT', 'AET', 'PEN'], true))) : null;
        $base = (int) ! $b + (int) ! League::where('external_id', $p->leagueId)->exists();
        $done = DB::table('football_imports')->where('pair', $key)->value('enriched') ?? 0;
        $details = count($types) > 1 ? ($total === null ? null : (int) ceil(max(0, $total - $done) / 20)) : 0;
        $s = app(FootballApiBudget::class)->summary();

        return ['pair' => $key, 'datasets' => array_values($types), 'fixtures' => $b ? count($b->payload) : null, 'eligible' => $total, 'base' => $base, 'details' => $details, 'max_attempts' => $details === null ? null : 2 * ($base + $details), 'capacity' => $s['status'] === 'HEALTHY' ? max(0, $s['left'] - $s['stop']) : 0, 'status' => $s['status']];
    }

    public function start(string $key, array $types, int $actor): void
    {
        DB::transaction(function () use ($key, $types, $actor) {
            DB::table('football_settings')->lockForUpdate()->find(1);
            $plan = $this->plan($key, $types);
            $previous = DB::table('football_imports')->where('pair', $key)->lockForUpdate()->first();
            $generation = 1;
            $values = ['datasets' => json_encode($types, JSON_THROW_ON_ERROR), 'state' => 'queued', 'updated_at' => now()];
            if ($previous) {
                if ($previous->state !== 'completed' || json_decode($previous->datasets, true) !== ['results'] || count($types) < 2) {
                    DataSettings::invalid();
                }
                $id = $previous->id;
                $generation = $previous->generation + 1;
                DB::table('football_imports')->where('id', $id)->update([...$values, 'generation' => $generation]);
            } else {
                $id = DB::table('football_imports')->insertGetId([...$values, 'pair' => $key, 'created_at' => now()]);
            }
            DataSettings::audit($actor, 'start', $plan);
            RunFootballImport::dispatch($id, $generation)->afterCommit();
        });
    }

    public function transition(int $id, string $action, int $actor): void
    {
        DB::transaction(function () use ($id, $action, $actor) {
            $r = DB::table('football_imports')->lockForUpdate()->find($id);
            $allowed = ['pause' => ['queued', 'running', 'deferred'], 'cancel' => ['queued', 'running', 'paused', 'deferred', 'failed'], 'resume' => ['paused', 'failed', 'deferred', 'cancelled']];
            if (! $r || ! in_array($r->state, $allowed[$action] ?? [], true)) {
                DataSettings::invalid();
            }
            $state = match ($action) {
                'pause' => 'paused','cancel' => 'cancelled','resume' => 'queued'
            };
            if ($action === 'resume') {
                $this->plan($r->pair, json_decode($r->datasets, true));
            }
            DB::table('football_imports')->where('id', $id)->update(['generation' => $r->generation + 1, 'state' => $state, 'reason' => null, 'updated_at' => now()]);
            DataSettings::audit($actor, $action, ['pair' => $r->pair, 'id' => $id]);
            if ($action === 'resume') {
                RunFootballImport::dispatch($id, $r->generation + 1)->afterCommit();
            }
        });
    }
}
