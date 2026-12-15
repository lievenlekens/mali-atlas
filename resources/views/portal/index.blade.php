@extends('layouts.app')
@section('title', __('atlas.my_plans'))
@section('content')
<div class="head"><div><h1>{{ auth()->user()->isInternal() ? 'Klantweergave' : __('atlas.my_plans') }}</h1>
<p class="sub">{{ auth()->user()->isInternal() ? 'Zo zien klanten hun gedeelde plannen.' : __('atlas.shared_sub') }}</p></div>
<div class="actions"><span class="powered">@include('partials.atlas-mark', ['size' => 16, 'color' => 'rgba(255,255,255,.75)']) powered by <strong>atlas.</strong></span></div></div>
@php($any = false)
@php($thisYear = (int) now()->year)
@php($MS = __('atlas.months'))
@foreach ($clients as $c)
@if ($c->plans->isNotEmpty())
@php($any = true)
@php($byYear = $c->plans->groupBy(fn ($p) => $p->mainYear())->sortKeysDesc())
<div class="card pi-card">
  <div class="client-head">@if ($c->logo_path)<span class="logo-preview"><img src="{{ route('clients.logo.show', $c) }}" alt="{{ $c->name }}"></span>@endif @if ($c->logo_path)<h2 class="sr-only">{{ $c->name }}</h2>@else<h2>{{ $c->name }}</h2>@endif</div>
  @php($recent = $byYear->filter(fn ($ps, $y) => $y >= $thisYear))
  @php($older = $byYear->filter(fn ($ps, $y) => $y < $thisYear))
  @if ($recent->isEmpty() && $older->isNotEmpty())@php($recent = $older->take(1))@php($older = $older->slice(1))@endif
  @foreach ([$recent, $older] as $gi => $group)
  @if ($group->isNotEmpty())
  @if ($gi === 1)<details class="pi-older"><summary>{{ __('atlas.older_years') }}<span>{{ $group->keys()->join(', ') }}</span></summary>@endif
  @foreach ($group as $y => $plans)
  <section class="pi-year">
    <header><h3>{{ $y }}</h3><span>{{ trans_choice('atlas.plans_in_year', $plans->count(), ['count' => $plans->count()]) }}</span></header>
    <div class="pi-grid">
      @foreach ($plans as $p)
      @php($in = $p->monthsInYear($y))
      @php($first = $p->calendar(1))
      @php($last = $p->calendar($p->monthCount()))
      <a class="pi-plan" href="{{ route('portal.plan', $p) }}">
        <span class="pi-top">
          @include('partials.atlas-mark', ['size' => 34, 'color' => '#013047'])
          <span class="pi-name"><strong>{{ $p->name }}</strong><em>{{ $p->period() }}</em></span>
          <span class="badge b-{{ $p->status }}">{{ __('atlas.plan_status')[$p->status] ?? $p->status }}</span>
        </span>
        <span class="pi-months" aria-label="{{ $p->period() }}">
          @for ($m = 1; $m <= 12; $m++)
          <span class="pi-m {{ in_array($m, $in, true) ? 'on' : '' }} {{ $y === $thisYear && $m === (int) now()->month ? 'now' : '' }}"><i></i><b>{{ mb_strtoupper(mb_substr($MS[$m - 1], 0, 1)) }}</b></span>
          @endfor
        </span>
        <span class="pi-foot">
          <span class="pi-flags">@foreach ($p->markets as $mk)<span class="mk-flag">@include('partials.flag', ['name' => $mk->name, 'size' => 14]){{ $mk->name }}</span>@endforeach</span>
          @if ($last[0] > $y)<span class="pi-note">{{ __('atlas.runs_until', ['month' => $p->monthWithYear($p->monthCount(), true)]) }}</span>
          @elseif ($first[0] < $y)<span class="pi-note">{{ __('atlas.started_in', ['month' => $p->monthWithYear(1, true)]) }}</span>@endif
        </span>
      </a>
      @endforeach
    </div>
  </section>
  @endforeach
  @if ($gi === 1)</details>@endif
  @endif
  @endforeach
</div>
@endif
@endforeach
@if (! $any)<div class="card"><p class="muted">{{ __('atlas.none_shared') }}</p></div>@endif
@endsection
