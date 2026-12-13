@extends('layouts.app')
@section('title', $plan->name)
@section('content')
@php($F = \App\Support\Format::class)
@if (auth()->user()->isInternal())<div class="flash">Je bekijkt dit plan zoals een beslisser van de klant het ziet. <a href="{{ route('plans.show', $plan) }}">Terug naar het plan</a></div>@endif
<div class="head">
  <div><p class="small muted" style="margin:0">{{ $plan->client->name }}</p><h1>{{ $plan->name }} · {{ $plan->year }}</h1>
  <p class="sub"><span class="badge b-{{ $plan->status }}">{{ \App\Models\Plan::STATUSES[$plan->status] }}</span></p></div>
  <div class="actions"><a class="btn ghost" href="{{ route('portal.print', $plan) }}" target="_blank">Afdrukken of pdf</a></div>
</div>
@if ($amounts)
<div class="grid g4">
  <div class="stat accent"><div class="l">Totaalbudget</div><div class="n">{{ $F::eur($plan->total_budget) }}</div></div>
  @foreach ($plan->markets->take(3) as $m)<div class="stat"><div class="l">{{ $m->name }}</div><div class="n">{{ $F::eur($plan->total_budget * $m->share_pct / 100) }}</div><div class="x">{{ $F::pct($m->share_pct) }}</div></div>@endforeach
</div>
@endif
@if ($plan->objectives)<div class="card" style="margin-top:20px"><h2>Doelstellingen</h2><p style="white-space:pre-line;margin:0">{{ $plan->objectives }}</p></div>@endif
<div class="card" style="margin-top:20px"><h2>{{ $amounts ? 'Budget per maand' : 'Kalender' }}</h2>
@include('plans._budget', ['rows' => $rows, 'amounts' => $amounts, 'internal' => false])
</div>
<div class="grid g2">
@if ($decisions->isNotEmpty())
<div class="card"><h2>Afspraken en beslissingen</h2>
@foreach ($decisions as $d)<div class="item"><strong>{{ $d->title }}</strong><div class="small muted">{{ $F::date($d->decided_on) }}{{ $d->decided_by ? ' · '.$d->decided_by : '' }}</div>@if ($d->reason)<div>{{ $d->reason }}</div>@endif</div>@endforeach
</div>@endif
@if ($tasks->isNotEmpty())
<div class="card"><h2>Taken</h2>
@foreach ($tasks as $t)<div class="item"><strong>{{ $t->title }}</strong> <span class="badge {{ $t->status === 'klaar' ? 'b-active' : ($t->status === 'bezig' ? 'b-approved' : 'b-draft') }}">{{ \App\Models\Task::STATUSES[$t->status] }}</span>
<div class="small muted">{{ collect([$t->assignee?->name, $t->due_on ? 'tegen '.$F::date($t->due_on) : null])->filter()->join(' · ') }}</div>@if ($t->description)<div>{{ $t->description }}</div>@endif</div>@endforeach
</div>@endif
</div>
@endsection
