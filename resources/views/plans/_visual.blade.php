{{--
  Grafische weergave van een plan: kerncijfers, kalender per kanaal, budget per maand, verdeling per kanaal.
  Verwacht: $plan, $rows, $calc, $amounts (bool). Optioneel: $showKpis (bool, standaard true).
  Toont nooit interne velden (management fee, mediakost, commissie, geboekt, gefactureerd).
--}}
@php
  $F = \App\Support\Format::class;
  $M = __('atlas.months');
  $showKpis ??= true;
  $palette = ['#007BB0', '#A8822E', '#6A5ACD', '#2E8B6A'];
  $marketIds = collect($rows)->pluck('market.id')->unique()->values()->all();
  $colorOf = fn ($marketId) => $palette[array_search($marketId, $marketIds, true) % count($palette)] ?? $palette[0];
  $monthTotals = \App\Services\BudgetCalculator::monthTotalsOf($rows);
  $maxMonth = max($monthTotals ?: [0]) ?: 1;
  $nowMonth = (int) $plan->year === (int) now()->year ? now()->month - 1 : null;
  $tracking = $calc->tracking($rows);
  $activeAll = collect($rows)->flatMap(fn ($r) => $r['active'])->unique()->sort()->values();
  $period = $activeAll->isEmpty() ? '—' : ($activeAll->count() === 12 ? ucfirst(__('atlas.whole_year')) : $M[$activeAll->first() - 1].' – '.$M[$activeAll->last() - 1]);
  $views = array_sum(array_map(fn ($r) => $r['impressions'] ?? 0, $rows));
  $clicks = array_sum(array_map(fn ($r) => $r['clicks'] ?? 0, $rows));
  // Opeenvolgende actieve maanden als één balk
  $runs = function (array $active) {
      $out = []; $start = null;
      for ($m = 1; $m <= 13; $m++) {
          $on = $m <= 12 && in_array($m, $active, true);
          if ($on && $start === null) { $start = $m; }
          if (! $on && $start !== null) { $out[] = [$start, $m - 1]; $start = null; }
      }
      return $out;
  };
@endphp

@if ($showKpis)
<div class="v-kpis">
  @if ($amounts)<div class="v-kpi main"><span class="l">{{ __('atlas.total_budget') }}</span><span class="n">{{ $F::eur($plan->total_budget) }}</span></div>@endif
  <div class="v-kpi"><span class="l">{{ __('atlas.channels') }}</span><span class="n">{{ count($rows) }}</span><span class="x">{{ count($marketIds) }} {{ trans_choice('atlas.markets_count', count($marketIds)) }}</span></div>
  <div class="v-kpi"><span class="l">{{ __('atlas.period') }}</span><span class="n sm">{{ $period }} {{ $plan->year }}</span></div>
  @if ($views)<div class="v-kpi"><span class="l">{{ __('atlas.expected_views') }}</span><span class="n">{{ $F::num($views) }}</span></div>@endif
  @if ($clicks)<div class="v-kpi"><span class="l">{{ __('atlas.expected_clicks') }}</span><span class="n">{{ $F::num($clicks) }}</span></div>@endif
  @if ($amounts && $tracking['has_realised'] && $tracking['planned'] > 0)
  @php($pctSpent = min(100, $tracking['realised'] / $tracking['planned'] * 100))
  <div class="v-kpi"><span class="l">{{ __('atlas.spent') }}</span><span class="n">{{ $F::pct($pctSpent) }}</span>
    <span class="v-progress" role="img" aria-label="{{ __('atlas.spent') }} {{ $F::pct($pctSpent) }}"><span style="width:{{ $pctSpent }}%"></span></span>
    <span class="x">{{ $F::eur($tracking['realised']) }} {{ __('atlas.of') }} {{ $F::eur($tracking['planned']) }}</span></div>
  @endif
</div>
@endif

<div class="card v-card">
  <div class="v-head"><h2>{{ __('atlas.calendar') }}</h2>
    @if (count($marketIds) > 1)<div class="v-legend">@foreach ($marketIds as $id)<span><i style="background:{{ $colorOf($id) }}"></i>{{ collect($rows)->firstWhere('market.id', $id)['market']->name }}</span>@endforeach</div>@endif
  </div>
  @if (! count($rows))<p class="muted">{{ __('atlas.no_rows') }}</p>@else
  <div class="v-cal" role="table" aria-label="{{ __('atlas.calendar') }}">
    <div class="v-row v-months" role="row"><div class="v-label" role="columnheader"></div>
      <div class="v-track">@foreach ($M as $i => $m)<span class="{{ $nowMonth === $i ? 'now' : '' }}" role="columnheader">{{ $m }}</span>@endforeach</div></div>
    @php($lastMarket = null)
    @foreach ($rows as $r)
      @if ($lastMarket !== $r['market']->id && count($marketIds) > 1)
        @php($lastMarket = $r['market']->id)
        <div class="v-group" role="row"><span style="color:var(--navy)">{{ $r['market']->name }}</span></div>
      @endif
      @php($rowMax = max($r['months'] ?: [0]) ?: 1)
      @php($color = $colorOf($r['market']->id))
      <div class="v-row" role="row">
        <div class="v-label" role="rowheader"><strong>{{ $r['placement']->channel }}</strong>@if ($r['placement']->media_partner)<span>{{ $r['placement']->media_partner }}</span>@endif</div>
        <div class="v-track">
          @foreach ($M as $i => $m)<span class="cell {{ $nowMonth === $i ? 'now' : '' }}" style="grid-column:{{ $i + 1 }}"></span>@endforeach
          @foreach ($runs($r['active']) as [$a, $b])
          <div class="v-bar" style="grid-column:{{ $a }} / {{ $b + 1 }};--c:{{ $color }}">
            @for ($m = $a; $m <= $b; $m++)
              @php($v = $r['months'][$m - 1])
              <span tabindex="0" style="opacity:{{ round(0.45 + 0.55 * $v / $rowMax, 2) }}"
                data-tip="{{ $r['placement']->channel }} · {{ $M[$m - 1] }}{{ $amounts ? ' · '.$F::eur($v) : '' }}"></span>
            @endfor
          </div>
          @endforeach
        </div>
      </div>
    @endforeach
  </div>
  <p class="v-note">{{ $amounts ? __('atlas.calendar_note_amounts') : __('atlas.calendar_note') }}</p>
  @endif
</div>

@if ($amounts && count($rows))
<div class="v-two">
<div class="card v-card">
  <div class="v-head"><h2>{{ __('atlas.budget_per_month') }}</h2><span class="muted small">{{ __('atlas.peak') }}: {{ $M[array_search(max($monthTotals), $monthTotals)] }} · {{ $F::eur(max($monthTotals)) }}</span></div>
  <div class="v-cols" role="img" aria-label="{{ __('atlas.budget_per_month') }}">
    @foreach ($monthTotals as $i => $v)
    <div class="v-col {{ $nowMonth === $i ? 'now' : '' }}" tabindex="0" data-tip="{{ $M[$i] }} · {{ $F::eur($v) }}">
      <div class="bar-wrap"><div class="bar" style="height:{{ $v > 0 ? max(2, round($v / $maxMonth * 100, 1)) : 0 }}%"></div></div>
      <span>{{ $M[$i] }}</span>
    </div>
    @endforeach
  </div>
</div>

<div class="card v-card">
  @php($byChannel = collect($rows)->sortByDesc('yearly')->values())
  @php($maxYear = $byChannel->max('yearly') ?: 1)
  <div class="v-head"><h2>{{ __('atlas.split_per_channel') }}</h2>@if ($tracking['has_realised'])<div class="v-legend"><span><i class="planned"></i>{{ __('atlas.planned') }}</span><span><i style="background:var(--navy)"></i>{{ __('atlas.spent') }}</span></div>@endif</div>
  <div class="v-split">
    @foreach ($byChannel as $r)
    @php($real = $r['placement']->realised_amount)
    <div class="v-hrow" tabindex="0" data-tip="{{ $r['placement']->channel }} · {{ __('atlas.planned') }} {{ $F::eur($r['yearly']) }}{{ $real !== null ? ' · '.__('atlas.spent').' '.$F::eur($real) : '' }}">
      <span class="name">{{ $r['placement']->channel }}@if (count($marketIds) > 1) <i class="dot" style="background:{{ $colorOf($r['market']->id) }}" aria-hidden="true"></i><em>{{ $r['market']->name }}</em>@endif</span>
      <span class="track"><span class="plan" style="width:{{ round($r['yearly'] / $maxYear * 100, 1) }}%;{{ $tracking['has_realised'] ? '' : 'background:'.$colorOf($r['market']->id) }}">
        @if ($real !== null && $r['yearly'] > 0)<span class="real" style="width:{{ min(100, round($real / $r['yearly'] * 100, 1)) }}%"></span>@endif
      </span></span>
      <span class="val">{{ $F::eur($r['yearly']) }}<em>{{ $F::pct($plan->total_budget > 0 ? $r['yearly'] / $plan->total_budget * 100 : 0) }}</em></span>
    </div>
    @endforeach
  </div>
</div>
</div>
@endif
<script src="{{ asset('js/tip.js') }}?v=1" defer></script>
