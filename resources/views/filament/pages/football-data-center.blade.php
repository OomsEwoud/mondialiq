<x-filament-panels::page>
<style>
.fdc{display:grid;gap:1rem;min-width:0;font-size:.9rem}.fdc *{min-width:0}.fdc nav,.fdc .row{display:flex;flex-wrap:wrap;gap:.65rem;align-items:center}.fdc article,.fdc .box{border:1px solid #8884;border-radius:14px;padding:1rem;overflow:auto}.fdc .cards{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,165px),1fr));gap:.8rem}.fdc strong{font-size:1.45rem;display:block;font-variant-numeric:tabular-nums}.fdc h2{font-weight:650;font-size:1.05rem;margin-bottom:.65rem}.fdc :is(input:not([type=checkbox]),select,button){border:1px solid #8886;border-radius:8px;padding:.5rem .75rem;color:inherit;background:transparent;max-width:100%}.fdc button{cursor:pointer}.fdc button:hover,.fdc button[aria-pressed=true],.fdc button.apply{background:#fbbf24;color:#171717}.fdc select option{color:#222;background:white}.fdc table{width:100%;text-align:left;white-space:nowrap;font-size:.8rem}.fdc td,.fdc th{padding:.5rem;border-bottom:1px solid #8883}.fdc progress{accent-color:#e6a10a;max-width:100%}.fdc label{display:block;margin:.4rem 0}.fdc small{opacity:.8}.fdc .warning{border-left:4px solid #f59e0b;padding:.75rem;background:#f59e0b15}.fdc input[type=checkbox]{accent-color:#d97706}.fdc code{white-space:normal;overflow-wrap:anywhere}
</style>
<div class="fdc">
<nav aria-label="Voetbalbeheer">
@foreach(['monitor'=>'Verbruik','config'=>'Competities en sync','imports'=>'Importbeheer','models'=>'Modelvergelijking','audit'=>'Wijzigingen'] as $key=>$label)
<button type="button" wire:click="$set('tab','{{ $key }}')" aria-pressed="{{ $tab===$key?'true':'false' }}">{{ $label }}</button>
@endforeach
</nav>
@if($errors->any())<div role="alert" class="warning">{{ $errors->first() }}</div>@endif
@if($notice)<p role="status">{{ $notice }}</p>@endif
@if($tab==='config')
<article>
<h2>Competities en seizoenen · versie {{ $revision }}</h2>
<p>{{ $revision?'Databaseconfiguratie':'Omgevingsconfiguratie tot de eerste opslag' }} · Verwijder een vinkje om een seizoen uit te schakelen. De automatische overgang voegt het nieuwe seizoen toe en behoudt het oude tot handmatige afsluiting.</p>
<label>Zoek op naam of API-ID <input type="search" wire:model.live.debounce.500ms="catalog"></label>
<small>Maximaal 30 lokale resultaten. Dekking per seizoen volgens de laatst ontvangen metadata. Een streepje betekent onbekend.</small>
<table><thead><tr><th>Competitie</th><th>Actief</th><th>Archief</th><th>Overgang</th><th>Duels</th><th>Zonder eindscore</th><th>FT zonder statistiek</th><th>Dekking</th></tr></thead><tbody>
@forelse($seasons as $s)
@php($key=$s->provider_id.':'.$s->season)
<tr wire:key="season-{{ $s->id }}"><td>{{ $s->name }} · {{ $key }}<br><small>{{ $s->observed_at }} UTC</small></td>
@foreach(['active','history','roll'] as $field)
<td><input aria-label="{{ $field }} {{ $key }}" type="checkbox" wire:model.live="settings.{{ $field }}" value="{{ $key }}"></td>
@endforeach
<td>{{ $s->stats->total }}</td><td>{{ $s->stats->missing??0 }}</td><td>{{ $s->stats->missing_stats??0 }}</td>
<td><details><summary>Gegevens</summary>@foreach(\App\Services\Football\DataSettings::COVERAGE as $name=>$path)
{{ $name }} {{ match(data_get($s->flags,$path)){true=>'✓',false=>'nee',default=>'–'} }}<br>
@endforeach</details></td></tr>
@empty<tr><td colspan="8">Geen lokale metadata. Laat de referentiesynchronisatie uitvoeren.</td></tr>@endforelse
</tbody></table>
@foreach(['active'=>'Actief','history'=>'Archief','roll'=>'Automatisch'] as $group=>$title)
<div class="row">{{ $title }}
@foreach($settings[$group]??[] as $pairKey)
<label><input type="checkbox" wire:model.live="settings.{{ $group }}" value="{{ $pairKey }}"> {{ $pairKey }}</label>
@endforeach</div>
@endforeach
</article>
<article><h2>Budget en verversing</h2>
<div class="row"><label>Dagprofiel <select wire:model="settings.limit">@foreach([100,7500,75000,150000] as $limit)<option value="{{ $limit }}">{{ $limit }}</option>@endforeach</select></label>
<label>Per minuut <input type="number" wire:model="settings.minute" min="1" max="450"></label>
<label>Stop achtergrond bij resterend % <input type="number" wire:model="settings.stop" min="25" max="95"></label></div>
<p>Minimale tussenperiode in minuten. 0 schakelt uit. Kalender vereist voor de overige taken. Dekking, wedstrijdstatus, planner en quotum kunnen de effectieve wachttijd verlengen.</p>
<div class="cards">
@foreach(['calendar'=>'Kalenders','live'=>'Live uitslagen','events'=>'Events','standings'=>'Standen','statistics'=>'Wedstrijdstatistieken','lineups'=>'Opstellingen','players'=>'Spelersstatistieken','injuries'=>'Blessures per team','odds'=>'Odds','predictions'=>'API-voorspellingen'] as $key=>$label)
<label>{{ $label }}<br><input type="number" min="0" max="10080" wire:model="settings.intervals.{{ $key }}"><br><small>Minimum {{ \App\Services\Football\DataSettings::MINUTES[$key] }} min.</small></label>
@endforeach
</div>
<button class="apply" wire:click="saveConfiguration" wire:confirm="Deze configuratie bepaalt de volgende synchronisaties. Opslaan?">Configuratie opslaan</button>
</article>
@elseif($tab==='imports')
<article><h2>Historische seizoenen</h2>
<div class="row"><select aria-label="Archiefseizoen" wire:model.live="pair"><option value="">Selecteer archiefseizoen</option>@foreach($history as $key)<option value="{{ $key }}">{{ $key }}</option>@endforeach</select>
@foreach(['results'=>'Uitslagen','statistics'=>'Wedstrijdstatistieken','players'=>'Spelersgegevens'] as $type=>$label)
<label><input type="checkbox" wire:model.live="types" value="{{ $type }}"> {{ $label }}</label>
@endforeach
<button wire:click="dryRun">Bereken zonder API-aanroep</button></div>
@if($quality)<p>{{ $quality['fixtures'] }} wedstrijden · {{ $quality['ft'] }} FT · {{ count($quality['issues']) }} bevindingen. Volledigheid en beschikbaarheid vóór aftrap vereisen afzonderlijke ML-controle.</p>@endif
@if($preview && $preview['pair']===$pair && $preview['datasets']===$types)
<div class="warning">Basis {{ $preview['base'] }} · details {{ $preview['details']??'nog onbekend, één per 20 duels' }} · maximale pogingen {{ $preview['max_attempts']??'2 × (basis + detailbatches)' }} · capaciteit {{ $preview['capacity'] }} ({{ $preview['status'] }}).
<label><input type="checkbox" wire:model="confirmed"> Ik bevestig dit importplan en het quotaverbruik.</label>
<button class="apply" wire:click="startImport" wire:loading.attr="disabled">Import inplannen</button></div>
@endif
</article>
<article wire:poll.visible.15s><h2>Voortgang</h2>
@forelse($imports as $r)
<div class="row"><b>{{ $r->pair }}</b> {{ $r->state }} {{ $r->reason }} · {{ $r->processed }}/{{ $r->expected??'?' }} · resterend {{ isset($r->expected)?max(0,$r->expected-$r->processed):'?' }} · details {{ $r->enriched }}
@foreach(['pause'=>'Pauzeer','cancel'=>'Annuleer','resume'=>'Hervat'] as $action=>$label)
@if(in_array($r->state,match($action){'pause'=>['queued','running','deferred'],'cancel'=>['queued','running','deferred','failed','paused'],default=>['paused','cancelled','deferred','failed']}))
<button wire:click="changeImport({{ $r->id }},'{{ $action }}')" wire:confirm="{{ $label }} vanaf het laatste controlepunt?">{{ $label }}</button>
@endif
@endforeach</div>
@empty<p>Geen imports ingepland.</p>@endforelse
</article>
@elseif($tab==='models')
<article><h2>Gepaarde 1X2-metingen</h2>
<p>Dezelfde afgewerkte wedstrijden. Laatste geldige vergelijking in het uur vóór de lokale publicatie. Geen backtests. Lagere verlies- en kalibratiefouten zijn beter.</p>
@forelse($reports as $versus=>$rows)
<h2>{{ $versus }}</h2><table><thead><tr><th>Model</th><th>Competitie</th><th>N</th><th>Juist</th><th>Brier</th><th>Log loss</th><th>Kalibratiefout</th></tr></thead>
@foreach($rows as $m)<tr><td>{{ $m['model'] }}</td><td>{{ $m['competition'] }} {{ $m['season'] }}</td><td>{{ $m['n'] }}</td><td>{{ round($m['accuracy']*100,2) }}%</td><td>{{ $m['brier'] }}</td><td>{{ $m['logLoss'] }}</td><td>{{ $m['ece'] }}</td></tr>@endforeach</table>
@empty<p>Er zijn nog geen geldige paren. ML en ensembles verschijnen pas na een afzonderlijke schaduwproef.</p>@endforelse</article>
@elseif($tab==='audit')
<article><h2>Laatste 100 wijzigingen</h2>@forelse($changes as $change)<details><summary>{{ $change->created_at }} UTC · {{ $change->action }} · {{ $change->user_id?'#'.$change->user_id:'automatisch of verwijderd account' }}</summary><code>{{ $change->details }}</code></details>@empty<p>Nog geen wijzigingen.</p>@endforelse</article>
@else
@include('filament.pages.football-monitor')
@endif
</div>
</x-filament-panels::page>
