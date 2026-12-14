@extends('layouts.app')
@section('title', 'Commissiefacturen in Exact')
@section('content')
@php($F = \App\Support\Format::class)
@php($M = \App\Models\Plan::MONTHS)
@php($linkOf = function ($invId, $lineId) use ($linked) {
    return $linked->first(fn ($s) => $s->exact_entry_id === $invId && ($s->exact_line_id === null || in_array($lineId, explode(',', (string) $s->exact_line_id), true)));
})
<div class="head"><div><p class="small"><a href="{{ route('plans.show', $plan) }}#commissie">&larr; {{ $plan->name }} · {{ $plan->period() }}</a></p>
<h1>Facturen van {{ $search ?: 'de partner' }} in Exact</h1>
<p class="sub">Per factuurlijn stelt Atlas een plan en een maand voor op basis van de omschrijving. Staan er twee commissies op één factuur, dan koppel je elke lijn apart.</p></div></div>
@include('partials.messages')
@error('exact')<div class="errors">{{ $message }}</div>@enderror
<form method="get" class="filters" style="margin-bottom:16px">
  <input type="text" name="leverancier" value="{{ $search }}" placeholder="Naam leverancier" aria-label="Naam leverancier"><button class="btn ghost">Zoeken</button>
</form>
@if ($error)<div class="errors">{{ $error }}</div>@endif
@if (! $error)
@if ($suppliers)<p class="small muted">Leverancier in Exact: {{ collect($suppliers)->pluck('Name')->join(', ') }} · plannen met commissie voor {{ $plan->commission_partner }}: {{ $plans->map(fn ($p) => $p->name.' '.$p->year)->join(', ') ?: 'geen' }}</p>@endif
@if (! $invoices)<div class="card"><p class="muted">Geen facturen gevonden.</p></div>@else
<form method="post" action="{{ route('commission.link', $plan) }}">@csrf
<div class="card">
  <div class="v-head"><h2>Factuurlijnen</h2><button class="btn gold">Aangevinkte lijnen koppelen</button></div>
  <p class="small muted" style="margin-top:-6px">Aangevinkt staan de lijnen waarvoor Atlas zeker is: de naam van het plan en het jaar staan in de omschrijving. Kijk de rest na en vink aan wat klopt.</p>
  <table class="ex-lines">
    <tr><th></th><th>Omschrijving</th><th class="num">Bedrag</th><th>Plan</th><th>Maand</th></tr>
    @php($i = 0)
    @foreach ($invoices as $inv)
    <tr class="ex-inv"><td colspan="5">
      <strong>Factuur {{ $inv['their_ref'] ?: $inv['number'] }}</strong> · {{ $inv['date']?->format('d-m-Y') }} · {{ $F::eur($inv['amount']) }} excl. btw ·
      @if ($inv['open'])<span class="badge b-draft">Nog open</span>@else<span class="badge b-active">Betaald{{ $inv['paid_on'] ? ' op '.$inv['paid_on']->format('d-m-Y') : '' }}</span>@endif
      @if (count($inv['lines']) > 1)<span class="small muted"> · {{ count($inv['lines']) }} lijnen</span>@endif
    </td></tr>
    @foreach ($inv['lines'] as $l)
    @php($done = $linkOf($inv['id'], $l['id']))
    @php($sg = $l['suggest'])
    <tr class="{{ $done ? 'ex-done' : '' }}">
      <td>@unless ($done)<input type="checkbox" name="lines[{{ $i }}][pick]" value="1" @checked($sg['sure']) aria-label="Lijn koppelen">@endunless</td>
      <td>{{ $l['description'] ?: '—' }}<div class="small muted">{{ $done ? '' : 'Voorstel: '.$sg['why'] }}</div></td>
      <td class="num">{{ $F::eur($l['amount']) }}</td>
      @if ($done)
      <td colspan="2"><span class="badge b-active">Gekoppeld</span> {{ $done->plan->name }} {{ $done->plan->period() }} · {{ $linked->filter(fn ($x) => $x->exact_entry_id === $inv['id'] && in_array($l['id'], explode(',', (string) $x->exact_line_id), true))->pluck('month')->sort()->map(fn ($mo) => $done->plan->monthName($mo))->join(', ') ?: $done->plan->monthName($done->month) }}</td>
      @else
      <td><select name="lines[{{ $i }}][plan_id]" aria-label="Plan"><option value="">— niet koppelen —</option>
        @foreach ($plans as $p)<option value="{{ $p->id }}" @selected($sg['plan']?->id === $p->id)>{{ $p->name }} {{ $p->period() }}</option>@endforeach</select></td>
      <td><select name="lines[{{ $i }}][month]" aria-label="Maand">@foreach ($M as $mi => $mn)<option value="{{ $mi + 1 }}" @selected($sg['month'] === $mi + 1)>{{ $mn }}</option>@endforeach
          @foreach (['q1', 'q2', 'q3', 'q4'] as $q)<option value="{{ $q }}" @selected($sg['month'] === $q)>{{ strtoupper($q) }} (3 maanden)</option>@endforeach</select>
        <input type="hidden" name="lines[{{ $i }}][entry_id]" value="{{ $inv['id'] }}">
        <input type="hidden" name="lines[{{ $i }}][line_id]" value="{{ $l['id'] }}">
        <input type="hidden" name="lines[{{ $i }}][line_description]" value="{{ mb_substr($l['description'], 0, 255) }}">
        <input type="hidden" name="lines[{{ $i }}][their_ref]" value="{{ $inv['their_ref'] }}">
        <input type="hidden" name="lines[{{ $i }}][number]" value="{{ $inv['number'] }}">
        <input type="hidden" name="lines[{{ $i }}][date]" value="{{ $inv['date']?->format('Y-m-d') }}">
        <input type="hidden" name="lines[{{ $i }}][amount]" value="{{ $l['amount'] }}">
        <input type="hidden" name="lines[{{ $i }}][open]" value="{{ $inv['open'] ? 1 : 0 }}">
        <input type="hidden" name="lines[{{ $i }}][paid_on]" value="{{ $inv['paid_on']?->format('Y-m-d') }}"></td>
      @endif
    </tr>
    @php($i++)
    @endforeach
    @endforeach
  </table>
  <div class="actions" style="margin-top:14px;justify-content:flex-end"><button class="btn gold">Aangevinkte lijnen koppelen</button></div>
</div>
</form>
@endif
@endif
@endsection
