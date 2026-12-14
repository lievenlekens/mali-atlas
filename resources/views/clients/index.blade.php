@extends('layouts.app')
@section('title', 'Klanten')
@section('content')
@php($F = \App\Support\Format::class)
@php($year = (int) now()->year)
@php($canCreate = in_array(auth()->user()->role, ['beheerder', 'accountmanager']))
<div class="head"><div><h1>Klanten</h1><p class="sub">{{ $clients->count() }} {{ $clients->count() === 1 ? 'klant' : 'klanten' }} · {{ $F::eur($clients->flatMap->plans->where('year', $year)->sum('total_budget')) }} in plannen voor {{ $year }}</p></div>
  @if ($canCreate)<div class="actions"><a class="btn" href="#nieuwe-klant" onclick="var d=document.getElementById('nieuwe-klant');d.open=true;d.querySelector('input').focus();return false;">Nieuwe klant</a></div>@endif
</div>

@if ($canCreate)
<details class="card new-client" id="nieuwe-klant" @if ($clients->isEmpty() || $errors->any()) open @endif>
  <summary><h2>Nieuwe klant</h2></summary>
  <form method="post" action="{{ route('clients.store') }}" class="filters">@csrf
    <input type="text" name="name" placeholder="Naam van de klant" required style="min-width:280px" aria-label="Naam van de klant">
    <select name="language" aria-label="Taal"><option value="nl">Nederlands</option><option value="fr">Frans</option><option value="en">Engels</option></select>
    <select name="vat_regime" aria-label="Btw">@foreach (\App\Models\Client::VAT_REGIMES as $k => $v)<option value="{{ $k }}">{{ $k === 'be' ? 'België (21% btw)' : ($k === 'eu' ? 'EU (btw verlegd)' : 'Buiten EU (geen btw)') }}</option>@endforeach</select>
    <button class="btn gold">Klant aanmaken</button>
  </form>
</details>
@endif

@if ($clients->isEmpty())
<div class="card empty">@include('partials.atlas-mark', ['size' => 56, 'color' => '#013047'])<p>Nog geen klanten. Maak de eerste aan met "Nieuwe klant".</p></div>
@else
<div class="client-grid">
@foreach ($clients as $c)
  @php($now = $c->plans->where('year', $year))
  <article class="client-card">
    <a class="cc-top" href="{{ route('clients.show', $c) }}">
      @if ($c->logo_path)<span class="cc-logo"><img src="{{ route('clients.logo.show', $c) }}" alt=""></span>
      @else<span class="cc-logo cc-initials" aria-hidden="true">{{ mb_strtoupper(mb_substr($c->name, 0, 1)) }}<i></i></span>@endif
      <span class="cc-name">{{ $c->name }}<em>{{ strtoupper($c->language) }} · {{ $c->vat_regime === 'be' ? 'btw 21%' : ($c->vat_regime === 'eu' ? 'btw verlegd' : 'geen btw') }}</em></span>
    </a>
    <div class="cc-now">
      <span class="l">{{ $year }}</span>
      @if ($now->isNotEmpty())<strong>{{ $F::eur($now->sum('total_budget')) }}</strong><span class="muted small">in {{ $now->count() }} {{ $now->count() === 1 ? 'plan' : 'plannen' }}</span>
      @else<span class="muted small">Geen plan voor {{ $year }}</span>@endif
    </div>
    @if ($c->plans->isNotEmpty())
    <ul class="cc-plans">
      @foreach ($c->plans->take(4) as $p)
      <li><a href="{{ route('plans.show', $p) }}"><span>{{ $p->name }} <em>{{ $p->period() }}</em></span><span class="badge b-{{ $p->status }}">{{ __('atlas.plan_status')[$p->status] ?? $p->status }}</span></a></li>
      @endforeach
      @if ($c->plans->count() > 4)<li class="more"><a href="{{ route('clients.show', $c) }}">Nog {{ $c->plans->count() - 4 }} {{ $c->plans->count() - 4 === 1 ? 'plan' : 'plannen' }}</a></li>@endif
    </ul>
    @else<p class="muted small cc-empty">Nog geen plannen. <a href="{{ route('clients.show', $c) }}">Maak het eerste plan</a>.</p>@endif
  </article>
@endforeach
</div>
@endif
@endsection
