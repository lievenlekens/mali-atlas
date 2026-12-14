@extends('layouts.app')
@section('title', $plan->name)
@section('content')
@php($F = \App\Support\Format::class)
@php($hasResults = $results->isNotEmpty() || $reports->isNotEmpty() || $highlight || $benchmarks->isNotEmpty())
@php($hasWork = $decisions->isNotEmpty() || $tasks->isNotEmpty())
<div class="v-hero">
  @include('partials.atlas-mark', ['size' => 300, 'color' => 'rgba(255,255,255,.07)', 'spin' => true, 'class' => 'v-hero-globe'])
  <div class="v-hero-main">
    <span class="v-hero-mark">@include('partials.atlas-mark', ['size' => 64, 'color' => '#ffffff', 'spin' => true])</span>
    <div>
      <h1>{{ $plan->name }} · {{ $plan->period() }}</h1>
      <p class="v-hero-sub"><span class="badge">{{ __('atlas.plan_status')[$plan->status] ?? $plan->status }}</span>@foreach (collect($rows)->pluck('market')->unique('id') as $m)<span class="mk-flag">@include('partials.flag', ['name' => $m->name, 'size' => 16]){{ $m->name }}</span>@endforeach</p>
    </div>
  </div>
  <div class="v-hero-side">@if ($plan->client->logo_path)<span class="v-client"><img src="{{ route('clients.logo.show', $plan->client) }}" alt="{{ $plan->client->name }}"></span>@else<span class="v-client-name">{{ $plan->client->name }}</span>@endif
    <a class="btn ghost" href="{{ route('portal.print', $plan) }}" target="_blank">{{ __('atlas.print_pdf') }}</a>
    <span class="powered">@include('partials.atlas-mark', ['size' => 16, 'color' => 'rgba(255,255,255,.75)']) powered by <strong>atlas.</strong></span></div>
</div>

@if (auth()->user()->isInternal())<div class="flash">Je bekijkt dit plan zoals een beslisser van de klant het ziet. <a href="{{ route('plans.show', $plan) }}">Terug naar het plan</a></div>@endif
<nav class="tabs" role="tablist" aria-label="{{ $plan->name }}">
  <button type="button" role="tab" data-tab="overzicht" aria-selected="true">{{ __('atlas.tab_overview') }}</button>
  @if (count($rows))<button type="button" role="tab" data-tab="cijfers" aria-selected="false">{{ __('atlas.tab_figures') }}</button>@endif
  @if ($hasResults)<button type="button" role="tab" data-tab="resultaten" aria-selected="false">{{ __('atlas.results') }}</button>@endif
  @if ($creatives->reject(fn ($c) => str_contains(mb_strtolower((string) $c->channel), 'video'))->isNotEmpty())<button type="button" role="tab" data-tab="advertenties" aria-selected="false">{{ __('atlas.ads_title') }}</button>@endif
  @if ($hasWork)<button type="button" role="tab" data-tab="opvolging" aria-selected="false">{{ __('atlas.tab_followup') }}</button>@endif
  @if (! empty($commission))<button type="button" role="tab" data-tab="commissie" aria-selected="false">{{ __('atlas.commission') }}</button>@endif
</nav>

<section class="tab-panel" data-panel="overzicht" role="tabpanel">
@include('portal._status')
@if ($plan->objectives)<div class="card"><h2>{{ __('atlas.objectives') }}</h2><p style="white-space:pre-line;margin:0">{{ $plan->objectives }}</p></div>@endif
@include('plans._visual', ['rows' => $rows, 'amounts' => $amounts, 'results' => $results])
@if ($amounts)<p class="vat-note">{{ $plan->client->vatNote() }}</p>@endif
</section>
@if ($hasResults)<section class="tab-panel" data-panel="resultaten" role="tabpanel">@include('portal._highlights')@include('portal._results')@include('portal._results_months')</section>@endif
@if ($creatives->reject(fn ($c) => str_contains(mb_strtolower((string) $c->channel), 'video'))->isNotEmpty())<section class="tab-panel" data-panel="advertenties" role="tabpanel">@include('portal._creatives')</section>@endif
@if (! empty($commission))<section class="tab-panel" data-panel="commissie" role="tabpanel">@include('portal._commission')</section>@endif
@if (count($rows))
<section class="tab-panel" data-panel="cijfers" role="tabpanel">
<div class="card v-card"><div class="v-head"><h2>{{ __('atlas.tab_figures') }}</h2>@if ($amounts)<span class="muted small">{{ $plan->client->vatNote() }}</span>@endif</div>
@include('plans._budget', ['rows' => $rows, 'amounts' => $amounts, 'internal' => false, 'split' => true])
</div>
</section>
@endif
@if ($hasWork)<section class="tab-panel" data-panel="opvolging" role="tabpanel">
<div class="grid g2">
@if ($decisions->isNotEmpty())
<div class="card"><h2>{{ __('atlas.decisions') }}</h2>
@foreach ($decisions as $d)<div class="item"><strong>{{ $d->title }}</strong><div class="small muted">{{ $F::date($d->decided_on) }}{{ $d->decided_by ? ' · '.$d->decided_by : '' }}</div>@if ($d->reason)<div>{{ $d->reason }}</div>@endif</div>@endforeach
</div>@endif
@if ($tasks->isNotEmpty())
<div class="card"><h2>{{ __('atlas.tasks') }}</h2>
@foreach ($tasks as $t)<div class="item"><strong>{{ $t->title }}</strong> <span class="badge {{ $t->status === 'klaar' ? 'b-active' : ($t->status === 'bezig' ? 'b-approved' : 'b-draft') }}">{{ __('atlas.task_status')[$t->status] ?? $t->status }}</span>
<div class="small muted">{{ collect([$t->assignee?->name, $t->due_on ? __('atlas.due').' '.$F::date($t->due_on) : null])->filter()->join(' · ') }}</div>@if ($t->description)<div>{{ $t->description }}</div>@endif</div>@endforeach
</div>@endif
</div>
</section>@endif
<script src="{{ asset('js/tabs.js') }}?v=2" defer></script>
@endsection