@extends('layouts.app')
@section('title', 'Rapport verwerken')
@section('content')
@php($F = \App\Support\Format::class)
<div class="head"><div><p class="small"><a href="{{ route('plans.show', $plan) }}#resultaten">&larr; {{ $plan->name }} · {{ $plan->period() }}</a></p>
<h1>{{ $report->title }}</h1>
<p class="sub">Atlas las {{ $report->original_name }}. Kijk de cijfers en het kanaal per campagne na. Er wordt pas iets bewaard als je bevestigt.</p></div></div>
@include('partials.messages')
@if ($error)
<div class="errors">{{ $error }}</div>
<p><a class="btn ghost" href="{{ route('plans.show', $plan) }}#resultaten">Terug, en de cijfers met de hand invullen</a></p>
@else
@if ($checks)
<div class="card checks"><h2>Wat Atlas in het rapport opmerkte</h2>
  <ul>@foreach ($checks as $c)<li>{{ $c }}</li>@endforeach</ul>
  <p class="small muted">Kijk deze punten na voor je bevestigt. Je kan elk cijfer hieronder nog aanpassen.</p>
</div>
@endif
<form method="post" action="{{ route('results.confirm', [$plan, $report]) }}">@csrf
<div class="card">
  <div class="v-head"><h2>Campagnes in het rapport</h2>
    <div class="actions"><label class="small muted" for="month">Maand</label>
      <select name="month" id="month">@foreach ($plan->monthNames() as $i => $mn)<option value="{{ $i + 1 }}" @selected(($month ?? $report->month) === $i + 1)>{{ $mn }} {{ $plan->calendar($i + 1)[0] }}</option>@endforeach</select></div></div>
  <p class="small muted" style="margin-top:-6px">Campagnes die bij hetzelfde kanaal horen, telt Atlas op. Bestaande cijfers van dat kanaal in die maand worden vervangen. Kies "niet gebruiken" voor campagnes die niet bij dit plan horen.</p>
  <table>
    <tr><th>Campagne</th><th>Kanaal in het plan</th><th class="num">Impressies</th><th class="num">Klikken</th><th class="num">Bereik</th><th class="num">CPM</th><th class="num">CPC</th><th class="num">Kosten (intern)</th></tr>
    @foreach ($campaigns as $i => $c)
    <tr>
      <td>{{ $c['name'] }}@unless ($c['suggest']['sure'])<div class="small muted">{{ $c['suggest']['placement_id'] ? 'Voorstel, kijk na' : 'Geen kanaal herkend' }}</div>@endunless</td>
      <td><select name="rows[{{ $i }}][placement_id]" aria-label="Kanaal voor {{ $c['name'] }}"><option value="">— niet gebruiken —</option>
        @foreach ($rows as $r)<option value="{{ $r['placement']->id }}" @selected($c['suggest']['placement_id'] === $r['placement']->id)>{{ $r['market']->name }} · {{ $r['placement']->channel }}</option>@endforeach</select></td>
      <td class="num"><input type="number" name="rows[{{ $i }}][impressions]" value="{{ $c['impressions'] }}" min="0" style="width:120px" aria-label="Impressies"></td>
      <td class="num"><input type="number" name="rows[{{ $i }}][clicks]" value="{{ $c['clicks'] }}" min="0" style="width:100px" aria-label="Klikken"></td>
      <td class="num"><input type="number" name="rows[{{ $i }}][reach]" value="{{ $c['reach'] }}" min="0" style="width:110px" aria-label="Bereik"></td>
      <td class="num"><input type="number" name="rows[{{ $i }}][cpm]" value="{{ $c['cpm'] ?? '' }}" min="0" step="0.001" style="width:80px" aria-label="CPM"></td>
      <td class="num"><input type="number" name="rows[{{ $i }}][cpc]" value="{{ $c['cpc'] ?? '' }}" min="0" step="0.001" style="width:80px" aria-label="CPC"></td>
      <td class="num"><input type="number" name="rows[{{ $i }}][spend]" value="{{ $c['spend'] }}" min="0" step="0.01" style="width:110px" aria-label="Kosten"></td>
    </tr>
    @endforeach
  </table>
  @if (($creatives ?? 0) > 0)
  <label class="check" style="margin-top:14px"><input type="checkbox" name="creatives" value="1" checked> Ook de {{ $creatives }} advertentiebeelden uit het rapport bij deze maand zetten (de klant ziet ze bij de resultaten; je kan er nadien verbergen)</label>
  @endif
  @if ($existing ?? 0)
  <p class="cm-todo" style="margin-top:14px"><strong>Voor {{ $plan->monthName(($month ?? $report->month)) }} staan al bevestigde cijfers.</strong> Wil je alleen de advertenties toevoegen, kies dan "Alleen advertenties toevoegen": de cijfers blijven dan zoals ze zijn.</p>
  @endif
  <div class="actions" style="margin-top:14px;justify-content:flex-end"><a class="btn ghost" href="{{ route('plans.show', $plan) }}#resultaten">Annuleren</a>
    @if (($creatives ?? 0) > 0)<button class="btn {{ ($existing ?? 0) ? 'gold' : 'ghost' }}" name="mode" value="ads">Alleen advertenties toevoegen</button>@endif
    <button class="btn {{ ($existing ?? 0) ? 'ghost' : 'gold' }}" name="mode" value="results">{{ ($existing ?? 0) ? 'Cijfers vervangen' : 'Bevestigen en in het plan zetten' }}</button></div>
</div>
</form>
@endif
@endsection
