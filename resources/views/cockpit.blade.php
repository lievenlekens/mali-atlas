@extends('layouts.app')
@section('title', 'Cockpit')
@section('content')
@php($h = (int) now()->format('G'))
<div class="head"><div><h1>{{ $h < 12 ? 'Goedemorgen' : ($h < 18 ? 'Goedemiddag' : 'Goedenavond') }}, {{ explode(' ', auth()->user()->name)[0] }}</h1>
  <p class="sub">Wat er vandaag aandacht vraagt in de lopende plannen.</p></div></div>

<div class="ck-kpis">
  <div class="v-kpi"><span class="l">Rapporten op te laden</span><span class="n">{{ $tot['reports'] }}</span></div>
  <div class="v-kpi"><span class="l">Commissie nog te factureren</span><span class="n">{{ $tot['invoice'] }}</span><span class="x">maanden</span></div>
  <div class="v-kpi"><span class="l">Facturen nog te betalen</span><span class="n">{{ $tot['pay'] }}</span></div>
  <div class="v-kpi"><span class="l">Open taken</span><span class="n">{{ $tot['tasks'] }}</span></div>
</div>

@if (! $cards)
<div class="card empty">@include('partials.atlas-mark', ['size' => 56, 'color' => '#013047'])<p>Geen lopende plannen. Maak er een aan bij <a href="{{ route('clients.index') }}">Klanten</a>.</p></div>
@else
<div class="ck-grid">
  @foreach ($cards as $c)
  @php($p = $c['plan'])
  <article class="ck-card {{ $c['items'] ? '' : 'calm' }}">
    <a class="ck-top" href="{{ route('plans.show', $p) }}">
      @if ($p->client->logo_path)<span class="cc-logo"><img src="{{ route('clients.logo.show', $p->client) }}" alt=""></span>
      @else<span class="cc-logo cc-initials" aria-hidden="true">{{ mb_strtoupper(mb_substr($p->client->name, 0, 1)) }}<i></i></span>@endif
      <span class="cc-name">{{ $p->name }} · {{ $p->year }}<em>{{ $p->client->name }} · <span class="badge b-{{ $p->status }}">{{ __('atlas.plan_status')[$p->status] ?? $p->status }}</span>@if ($c['last']) · cijfers t/m {{ \App\Models\Plan::MONTHS[$c['last'] - 1] }}@endif</em></span>
    </a>
    @if ($c['items'])
    <ul class="ck-items">@foreach ($c['items'] as $i)<li class="{{ $i['kind'] }}"><a href="{{ $i['link'] }}"><i aria-hidden="true"></i>{{ $i['text'] }}</a></li>@endforeach</ul>
    @else
    <p class="ck-ok">@include('partials.atlas-mark', ['size' => 18, 'color' => '#2E8B6A']) Alles bij</p>
    @endif
  </article>
  @endforeach
</div>
@endif
@endsection
