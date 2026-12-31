<?php

namespace App\Filament\Pages;

use App\Models\Fixture;
use App\Services\Apis\FootballApiBudget;
use App\Services\Football\CompetitionConfig;
use App\Services\Football\DataSettings;
use App\Services\Football\ImportManager;
use App\Services\MachineLearning\HistoricalDataAudit;
use App\Services\Prediction\ForecastHistory;
use Filament\Facades\Filament;
use Filament\Pages\Page;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Locked;
use Livewire\WithPagination;

class FootballDataCenter extends Page
{
    use WithPagination;

    protected static ?string $title = 'Football Data Center';

    protected static string|\UnitEnum|null $navigationGroup = 'Competition Data';

    protected string $view = 'filament.pages.football-data-center';

    public string $tab = 'monitor';

    public string $search = '';

    public string $filter = '';

    public string $catalog = '';

    public array $settings = [];

    public string $pair = '';

    public array $types = ['results'];

    public bool $confirmed = false;

    #[Locked]
    public int $revision = 0;

    #[Locked]
    public array $preview = [];

    #[Locked]
    public string $notice = '';

    public static function canAccess(): bool
    {
        return auth()->user()?->canAccessPanel(Filament::getPanel('admin')) === true;
    }

    public function mount(): void
    {
        abort_unless(static::canAccess(), 403);
        $row = DB::table('football_settings')->find(1);
        $this->revision = $row->revision;
        $this->settings = json_decode($row->options, true) ?: [
            'limit' => config('api-football.quota.profile'), 'minute' => config('football_sync.max_requests_per_minute'), 'stop' => 25,
            'active' => array_map(fn ($p) => $p->key(), CompetitionConfig::configured()), 'history' => array_values(array_filter(explode(',', (string) config('api-football.ml_competitions')))), 'roll' => [],
            'intervals' => [...DataSettings::MINUTES, 'injuries' => 0, 'odds' => config('api-football.market_sync_enabled') ? 360 : 0]];
    }

    private function actor(): int
    {
        abort_unless(static::canAccess(), 403);
        $id = auth()->id();
        $key = 'football-admin:'.$id;
        abort_if(RateLimiter::tooManyAttempts($key, 30), 429);
        RateLimiter::hit($key, 60);

        return $id;
    }

    public function saveConfiguration(): void
    {
        $id = $this->actor();
        DataSettings::save($this->settings, $this->revision, $id);
        $this->revision++;
        $this->notice = 'Configuratie opgeslagen.';
        $this->preview = [];
    }

    public function dryRun(): void
    {
        $this->actor();
        $this->confirmed = false;
        $this->preview = [];
        $this->validate(['types' => ['required', 'array', 'max:3'], 'types.*' => ['string', 'distinct', 'in:results,statistics,players'], 'pair' => ['required', 'string', 'max:20']]);
        $this->preview = app(ImportManager::class)->plan($this->pair, $this->types);
    }

    public function startImport(): void
    {
        $id = $this->actor();
        if (! $this->confirmed || ! $this->preview || $this->preview['pair'] !== $this->pair || $this->preview['datasets'] !== $this->types) {
            DataSettings::invalid();
        }
        app(ImportManager::class)->start($this->pair, $this->types, $id);
        $this->preview = [];
        $this->confirmed = false;
        $this->notice = 'Import in de wachtrij.';
    }

    public function changeImport(int $id, string $action): void
    {
        $actor = $this->actor();
        app(ImportManager::class)->transition($id, $action, $actor);
        $this->notice = 'Importstatus bijgewerkt.';
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedFilter(): void
    {
        $this->resetPage();
    }

    protected function getViewData(): array
    {
        abort_unless(static::canAccess(), 403);

        return match ($this->tab) {
            'config' => $this->catalogue(),
            'imports' => $this->imports(),
            'models' => ['reports' => app(ForecastHistory::class)->report()],
            'audit' => ['changes' => DB::table('football_changes')->latest('id')->limit(100)->get()],
            default => $this->monitor(),
        };
    }

    private function catalogue(): array
    {
        $search = mb_substr(trim($this->catalog), 0, 80);
        $items = DB::table('football_seasons')->where(fn ($q) => $q->where('name', 'like', '%'.$search.'%')->orWhere('provider_id', (int) $search))->orderByDesc('season')->orderBy('name')->limit(30)->get();
        $counts = Fixture::query()->join('leagues', 'fixtures.league_id', '=', 'leagues.id')
            ->whereIn('leagues.external_id', $items->pluck('provider_id'))
            ->whereIn('fixtures.season', $items->pluck('season'))
            ->groupBy('leagues.external_id', 'fixtures.season')
            ->selectRaw("leagues.external_id as provider_id, fixtures.season, count(*) as total,
                sum(case when status_short in ('FT','PEN','AET') and (fulltime_home_goals is null or fulltime_away_goals is null) then 1 else 0 end) as missing,
                sum(case when status_short in ('FT','PEN','AET') and statistics_synced_at is null then 1 else 0 end) as missing_stats")
            ->get()->keyBy(fn ($row) => $row->provider_id.':'.$row->season);
        foreach ($items as $item) {
            $item->stats = $counts->get($item->provider_id.':'.$item->season, (object) ['total' => 0]);
            $item->flags = json_decode($item->coverage, true);
        }

        return ['seasons' => $items];
    }

    private function imports(): array
    {
        $imports = DB::table('football_imports')->latest('id')->get();
        $history = DataSettings::get()['history'] ?? [];
        $quality = in_array($this->pair, $history, true) ? app(HistoricalDataAudit::class)->inspect(CompetitionConfig::configured($this->pair)[0]) : null;

        return compact('imports', 'history', 'quality');
    }

    private function monitor(): array
    {
        $budget = app(FootballApiBudget::class)->summary();
        $today = DB::table('football_requests')->where('created_at', '>=', now('UTC')->startOfDay());
        $series = DB::table('football_requests')->where('created_at', '>=', now()->subDays(13)->startOfDay())->where('attempt', '>', 0)->selectRaw('date(created_at) as day, count(*) as calls')->groupByRaw('date(created_at)')->orderBy('day')->get();
        $groups = (clone $today)->selectRaw("endpoint, service, caller, competition, sum(case when attempt>0 then 1 else 0 end) as calls, sum(case when attempt=0 then 1 else 0 end) as hits, sum(case when attempt>1 then 1 else 0 end) as retries, sum(case when result='empty' then 1 else 0 end) as empty_count, sum(case when result='success' then 1 else 0 end) as successes, sum(case when result in ('http_error','api_error','connection') then 1 else 0 end) as errors, avg(case when attempt>0 then duration_ms end) as duration, avg(case when attempt>0 then records end) as rows_avg")->groupBy('endpoint', 'service', 'caller', 'competition')->orderByDesc('calls')->get();
        $lastHour = DB::table('football_requests')->where('attempt', '>', 0)->where('created_at', '>=', now()->subHour())->count();
        $projection = (int) ceil($lastHour * now()->diffInMinutes(now()->endOfDay()) / 60);
        $average = $series->where('day', '<', today()->toDateString())->avg('calls');
        $alert = $budget['status'] !== 'HEALTHY' || $budget['blocked'] > now()->timestamp || $projection >= $budget['left'] - $budget['reserve'] || ($average && $groups->sum('calls') > 2 * $average);
        $term = '%'.mb_substr($this->search, 0, 80).'%';
        $logs = DB::table('football_requests')->when($this->filter, fn ($q) => $q->where('result', $this->filter))->when($this->search, fn ($q) => $q->where(fn ($q) => $q->where('caller', 'like', $term)->orWhere('endpoint', 'like', $term)->orWhere('competition', 'like', $term)->orWhere('service', 'like', $term)))->latest('id')->simplePaginate(25);

        return compact('budget', 'series', 'groups', 'projection', 'lastHour', 'alert', 'logs');
    }
}
