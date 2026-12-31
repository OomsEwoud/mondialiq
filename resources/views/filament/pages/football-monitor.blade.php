<div class="fdc" wire:poll.visible.20s>
@if($alert)<div role="status" class="warning">Controleer het budget · {{ $budget['status'] }}. Onbekend quotum, blokkering, sterk verhoogd verbruik of dreigende uitputting. @if($budget['blocked']>time()) Geblokkeerd tot {{ gmdate('H:i:s',$budget['blocked']) }} UTC. @endif</div>@endif
<div class="cards">
<article>Dag · lokaal over<strong>{{ $budget['left'] }} / {{ $budget['limit'] }}</strong><progress max="{{ $budget['limit'] }}" value="{{ $budget['left'] }}"></progress><br>{{ $budget['reserve'] }} gereserveerd</article>
<article>Minuut · lokaal over<strong>{{ $budget['minuteLeft'] }} / {{ $budget['minute'] }}</strong><progress max="{{ $budget['minute'] }}" value="{{ $budget['minuteLeft'] }}"></progress><br>{{ $budget['observed']?gmdate('d/m H:i:s',$budget['observed']).' UTC':'Geen providerheaders' }}</article>
<article>HTTP vandaag<strong>{{ $groups->sum('calls') }}</strong>{{ $groups->sum('hits') }} cachehits · {{ $groups->sum('errors') }} fouten</article>
<article>Raming tot middernacht<strong>~{{ $projection }}</strong>Bij {{ $lastHour }} pogingen per uur</article>
</div>
<article><h2>HTTP-pogingen · 14 dagen UTC</h2>
@forelse($series as $point)
<div class="row">{{ $point->day }} <progress aria-label="{{ $point->day }}" style="width:60%" max="{{ $series->max('calls') }}" value="{{ $point->calls }}"></progress> {{ $point->calls }}</div>
@empty<p>Nog geen gemeten verzoeken.</p>@endforelse
</article>
<article><h2>Vandaag per bron</h2><table><thead><tr>@foreach(['Endpoint','Service','Taak','Competitie','HTTP','Cache','Retries','Geslaagd','Leeg','Fouten','Gem. ms','Records / HTTP'] as $label)<th>{{ $label }}</th>@endforeach</tr></thead><tbody>
@foreach($groups as $g)<tr>@foreach([$g->endpoint,$g->service,$g->caller,$g->competition??'–',$g->calls,$g->hits,$g->retries,$g->successes,$g->empty_count,$g->errors,isset($g->duration)?round($g->duration):'–',isset($g->rows_avg)?round($g->rows_avg,1):'–'] as $v)<td>{{ $v }}</td>@endforeach</tr>@endforeach
</tbody></table></article>
<article><h2>Verzoeklogboek</h2><div class="row">
<input aria-label="Zoek in verzoeken" placeholder="Endpoint, taak, service of paar" type="search" wire:model.live.debounce.500ms="search">
<select aria-label="Resultaat" wire:model.live="filter"><option value="">Alle resultaten</option>@foreach(['success','empty','connection','http_error','api_error','cache'] as $value)<option value="{{ $value }}">{{ $value }}</option>@endforeach</select></div>
<table><thead><tr>@foreach(['UTC','Endpoint','Service','Taak','Paar','Status','Resultaat','Poging','ms','Records','Pagina','Dag over','Minuut over'] as $label)<th>{{ $label }}</th>@endforeach</tr></thead><tbody>
@forelse($logs as $log)<tr>@foreach(['created_at','endpoint','service','caller','competition','status','result','attempt','duration_ms','records','page','daily_left','minute_left'] as $field)<td>{{ $log->$field??'–' }}</td>@endforeach</tr>
@empty<tr><td colspan="13">Geen resultaten.</td></tr>@endforelse
</tbody></table>{{ $logs->links() }}</article>
</div>
