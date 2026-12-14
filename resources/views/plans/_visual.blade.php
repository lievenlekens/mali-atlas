{{--
  Grafische weergave van een plan: kerncijfers, markten, kalender per kanaal, budget per maand, verdeling per kanaal.
  Verwacht: $plan, $rows, $calc, $amounts (bool). Optioneel: $showKpis (bool, standaard true).
  Toont nooit interne velden (management fee, mediakost, commissie, geboekt, gefactureerd).
  Elke markt heeft een vaste kleur; met de marktkaarten bovenaan filter je alles op één markt.
--}}
@php
  $F = \App\Support\Format::class;
  $M = $plan->localNames();
  $showKpis ??= true;
  $palette = ['#007BB0', '#A8822E', '#6A5ACD', '#2E8B6A'];
  $uid = 'v'.$plan->id.'-'.substr(md5(uniqid('', true)), 0, 5);
  $nowMonth = (($cm = $plan->currentMonth()) ? $cm - 1 : null);
  $NM = $plan->monthCount();
  $tracking = $calc->tracking($rows);
  // Gehaald tegenover verwacht per kanaal en maand (alleen bevestigde resultaten), voor de kalender
  $results ??= collect();
  $resBy = $results->keyBy(fn ($x) => $x->placement_id.'-'.$x->month);
  $hasRes = $results->isNotEmpty();

  // Per markt: kleur, aandeel, totaal, maanden, kanalen
  $markets = [];
  foreach ($rows as $r) {
      $id = $r['market']->id;
      if (! isset($markets[$id])) {
          $markets[$id] = ['name' => $r['market']->name, 'share' => (float) $r['market']->share_pct, 'color' => $palette[count($markets) % count($palette)],
              'yearly' => 0.0, 'months' => array_fill(0, $NM, 0.0), 'channels' => [], 'groups' => 0, 'active' => []];
      }
      $markets[$id]['yearly'] += $r['yearly'];
      $markets[$id]['channels'][$r['placement']->channel] = true;
      if ($r['placement']->subgroup) { $markets[$id]['groups']++; }
      $markets[$id]['active'] = array_values(array_unique(array_merge($markets[$id]['active'], $r['active'])));
      foreach ($r['months'] as $i => $v) { $markets[$id]['months'][$i] += $v; }
  }
  $multi = count($markets) > 1;
  $periodOf = function (array $active) use ($M, $NM, $plan) {
      sort($active);
      return ! $active ? '—' : (count($active) === $NM ? ucfirst(__($plan->isCalendarYear() ? 'atlas.whole_year' : 'atlas.whole_period')) : $M[$active[0] - 1].' – '.$M[end($active) - 1]);
  };
  $monthTotals = \App\Services\BudgetCalculator::monthTotalsOf($rows);
  $maxMonth = max($monthTotals ?: [0]) ?: 1;
  $activeAll = collect($markets)->flatMap(fn ($m) => $m['active'])->unique()->values()->all();
  $views = array_sum(array_map(fn ($r) => $r['impressions'] ?? 0, $rows));
  $clicks = array_sum(array_map(fn ($r) => $r['clicks'] ?? 0, $rows));
  $runs = function (array $active) use ($NM) {
      $out = []; $start = null;
      for ($m = 1; $m <= $NM + 1; $m++) {
          $on = $m <= $NM && in_array($m, $active, true);
          if ($on && $start === null) { $start = $m; }
          if (! $on && $start !== null) { $out[] = [$start, $m - 1]; $start = null; }
      }
      return $out;
  };
@endphp

<div class="v-root" id="{{ $uid }}">
@if ($showKpis)
<div class="v-kpis">
  @if ($amounts)<div class="v-kpi main"><span class="l">{{ __('atlas.total_budget') }}</span><span class="n">{{ $F::eur($plan->total_budget) }}</span></div>@endif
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

@if (count($markets))
<div class="v-markets {{ $multi ? '' : 'single' }}">
  @foreach ($markets as $id => $mk)
  @php($mMax = max($mk['months']) ?: 1)
  <button type="button" class="v-mk" data-filter="{{ $id }}" style="--c:{{ $mk['color'] }}" aria-pressed="false" @disabled(! $multi)>
    <span class="v-mk-top"><span class="v-mk-name">@include('partials.flag', ['name' => $mk['name'], 'size' => 22, 'color' => $mk['color']]){{ $mk['name'] }}</span><span class="v-mk-share">{{ $F::pct($mk['share']) }}</span></span>
    @if ($amounts)<span class="v-mk-amount">{{ $F::eur($mk['yearly']) }}</span>@endif
    <span class="v-mk-meta">{{ trans_choice('atlas.channels_count', count($mk['channels']), ['count' => count($mk['channels'])]) }}@if ($mk['groups']) · {{ trans_choice('atlas.groups_count', $mk['groups'], ['count' => $mk['groups']]) }}@endif · {{ $periodOf($mk['active']) }}</span>
    <span class="v-mk-spark" aria-hidden="true">@foreach ($mk['months'] as $i => $v)<i style="height:{{ $v > 0 ? max(8, round($v / $mMax * 100)) : 0 }}%"></i>@endforeach</span>
  </button>
  @endforeach
</div>
@endif

<div class="card v-card">
  <div class="v-head"><h2>{{ __('atlas.calendar') }}</h2></div>
  @if (! count($rows))<p class="muted">{{ __('atlas.no_rows') }}</p>@else
  <div class="v-cal" role="table" aria-label="{{ __('atlas.calendar') }}">
    <div class="v-row v-months" role="row"><div class="v-label" role="columnheader"></div>
      <div class="v-track">@foreach ($M as $i => $m)<span class="{{ $nowMonth === $i ? 'now' : '' }}" role="columnheader">{{ $m }}</span>@endforeach</div></div>
    @foreach ($markets as $mid => $mk)
      @php($mRows = collect($rows)->filter(fn ($r) => $r['market']->id === $mid)->values())
      @php($mMax = max($mk['months']) ?: 1)
      <div class="v-mgroup{{ $multi ? '' : ' open' }}" data-market="{{ $mid }}" style="--c:{{ $mk['color'] }}">
      <button type="button" class="v-row v-mrow" aria-expanded="{{ $multi ? 'false' : 'true' }}" data-cal-toggle>
        <span class="v-label"><span class="v-mname">@include('partials.flag', ['name' => $mk['name'], 'size' => 20, 'color' => $mk['color']]){{ $mk['name'] }}</span><span class="v-mmeta">@if ($mk['groups'] && count($mk['channels']) === 1){{ trans_choice('atlas.groups_count', $mk['groups'], ['count' => $mk['groups']]) }}@else{{ trans_choice('atlas.channels_count', count($mk['channels']), ['count' => count($mk['channels'])]) }}@endif<i class="chev" aria-hidden="true"></i></span></span>
        <span class="v-track">
          @foreach ($M as $i => $m)<span class="cell {{ $nowMonth === $i ? 'now' : '' }}" style="grid-column:{{ $i + 1 }}"></span>@endforeach
          @foreach ($runs($mk['active']) as [$a, $b])
          <span class="v-bar v-mbar" style="grid-column:{{ $a }} / {{ $b + 1 }};--c:{{ $mk['color'] }}">
            @for ($m = $a; $m <= $b; $m++)
              @php($v = $mk['months'][$m - 1])
              @php($gw = $mRows->reduce(function ($c, $r) use ($resBy, $m) { $x = $resBy[$r['placement']->id.'-'.$m] ?? null; if (! $x) return $c; $e = \App\Services\BudgetCalculator::expectedByMonth($r)[$m]; if ($x->impressions && ($e['views'] ?? 0) > 0) { $c[0] += $x->impressions; $c[1] += $e['views']; } return $c; }, [0, 0]))
              <span style="--o:{{ round(0.45 + 0.55 * $v / $mMax, 2) }}" data-tip="{{ $mk['name'] }} · {{ $M[$m - 1] }}{{ $amounts ? ' · '.$F::eur($v) : '' }}{{ $gw[1] > 0 ? ' · '.__('atlas.achieved').' '.$F::num($gw[0]).' '.mb_strtolower(__('atlas.views')).' ('.$F::diffPct($gw[0], $gw[1]).')' : '' }}">@if ($gw[1] > 0)<b class="v-res {{ $gw[0] >= $gw[1] * 0.995 ? 'pos' : 'neg' }}" aria-hidden="true"></b>@endif</span>
            @endfor
          </span>
          @endforeach
        </span>
      </button>
      <div class="v-chs">
      @foreach ($mRows as $r)
      @php($rowMax = max($r['months'] ?: [0]) ?: 1)
      <div class="v-row v-ch" role="row">
        <div class="v-label" role="rowheader"><strong>{{ $r['placement']->subgroup ?: $r['placement']->channel }}</strong>@if ($r['placement']->media_partner)<span>{{ $r['placement']->media_partner }}</span>@endif</div>
        <div class="v-track">
          @foreach ($M as $i => $m)<span class="cell {{ $nowMonth === $i ? 'now' : '' }}" style="grid-column:{{ $i + 1 }}"></span>@endforeach
          @foreach ($runs($r['active']) as [$a, $b])
          <div class="v-bar" style="grid-column:{{ $a }} / {{ $b + 1 }};--c:{{ $mk['color'] }}">
            @for ($m = $a; $m <= $b; $m++)
              @php($v = $r['months'][$m - 1])
              @php($res = $resBy[$r['placement']->id.'-'.$m] ?? null)
              @php($e = $res ? \App\Services\BudgetCalculator::expectedByMonth($r)[$m] : null)
              @php($useViews = $res && $res->impressions && ($e['views'] ?? 0) > 0)
              @php($got = $res ? ($useViews ? $res->impressions : $res->clicks) : null)
              @php($want = $res ? ($useViews ? $e['views'] : ($e['clicks'] ?? 0)) : null)
              <span tabindex="0" style="--o:{{ round(0.45 + 0.55 * $v / $rowMax, 2) }}"
                data-tip="{{ $mk['name'] }} · {{ $r['placement']->label() }} · {{ $M[$m - 1] }}{{ $amounts ? ' · '.$F::eur($v) : '' }}{{ $got && $want ? ' · '.__('atlas.achieved').' '.$F::num($got).' '.mb_strtolower($useViews ? __('atlas.views') : __('atlas.clicks')).' ('.$F::diffPct($got, $want).')' : '' }}">@if ($got && $want)<b class="v-res {{ $got >= $want * 0.995 ? 'pos' : 'neg' }}" aria-hidden="true"></b>@endif</span>
            @endfor
          </div>
          @endforeach
        </div>
      </div>
      @endforeach
      </div>
      </div>
    @endforeach
  </div>
  <p class="v-note">@if ($multi){{ __('atlas.calendar_open_hint') }} @endif{{ $amounts ? __('atlas.calendar_note_amounts') : __('atlas.calendar_note') }}@if ($hasRes) {{ __('atlas.calendar_note_results') }}@endif</p>
  @endif
</div>

@if ($amounts && count($rows))
<div class="v-two">
<div class="card v-card">
  <div class="v-head"><h2>{{ __('atlas.budget_per_month') }}</h2>
    @if ($multi)<div class="v-legend">@foreach ($markets as $id => $mk)<span data-market="{{ $id }}" class="mk-flag"><i style="background:{{ $mk['color'] }}"></i>@include('partials.flag', ['name' => $mk['name'], 'size' => 14, 'color' => $mk['color']]){{ $mk['name'] }}</span>@endforeach</div>@endif
  </div>
  <div class="v-cols" role="img" aria-label="{{ __('atlas.budget_per_month') }}">
    @foreach ($monthTotals as $i => $v)
    <div class="v-col {{ $nowMonth === $i ? 'now' : '' }}" tabindex="0" data-month="{{ $M[$i] }}" data-total="{{ round($v, 2) }}"
      data-tip="{{ $M[$i] }} · {{ $F::eur($v) }}{{ $multi ? ' ('.collect($markets)->map(fn ($mk) => $mk['name'].' '.$F::eur($mk['months'][$i]))->join(', ').')' : '' }}">
      <div class="bar-wrap"><div class="stack">
        @foreach (array_reverse($markets, true) as $id => $mk)
        <div class="seg" data-market="{{ $id }}" data-v="{{ round($mk['months'][$i], 2) }}" data-name="{{ $mk['name'] }}" style="height:{{ round($mk['months'][$i] / $maxMonth * 100, 2) }}%;background:{{ $mk['color'] }}"></div>
        @endforeach
      </div></div>
      <span>{{ $M[$i] }}</span>
    </div>
    @endforeach
  </div>
</div>

<div class="card v-card">
  @php($byChannel = collect($rows)->sortByDesc('yearly')->values())
  @php($maxYear = $byChannel->max('yearly') ?: 1)
  <div class="v-head"><h2>{{ collect($rows)->every(fn ($r) => $r['placement']->subgroup) && collect($rows)->pluck('placement.channel')->unique()->count() === 1 ? __('atlas.split_per_group', ['channel' => $rows[0]['placement']->channel]) : __('atlas.split_per_channel') }}</h2>@if ($tracking['has_realised'])<div class="v-legend"><span><i class="planned"></i>{{ __('atlas.planned') }}</span><span><i style="background:var(--navy)"></i>{{ __('atlas.spent') }}</span></div>@endif</div>
  <div class="v-split">
    @foreach ($byChannel as $r)
    @php($real = $r['placement']->realised_amount)
    @php($mk = $markets[$r['market']->id])
    <div class="v-hrow" tabindex="0" data-market="{{ $r['market']->id }}" data-v="{{ round($r['yearly'], 2) }}"
      data-tip="{{ $mk['name'] }} · {{ $r['placement']->label() }} · {{ __('atlas.planned') }} {{ $F::eur($r['yearly']) }}{{ $real !== null ? ' · '.__('atlas.spent').' '.$F::eur($real) : '' }}">
      <span class="name">{{ $r['placement']->label() }}@if ($multi)<em class="mk-flag">@include('partials.flag', ['name' => $mk['name'], 'size' => 12, 'color' => $mk['color']]){{ $mk['name'] }}</em>@endif</span>
      <span class="track"><span class="plan" style="width:{{ round($r['yearly'] / $maxYear * 100, 1) }}%;{{ $tracking['has_realised'] ? '' : 'background:'.$mk['color'] }}">
        @if ($real !== null && $r['yearly'] > 0)<span class="real" style="width:{{ min(100, round($real / $r['yearly'] * 100, 1)) }}%"></span>@endif
      </span></span>
      <span class="val">{{ $F::eur($r['yearly']) }}<em>{{ $F::pct($plan->total_budget > 0 ? $r['yearly'] / $plan->total_budget * 100 : 0) }}</em></span>
    </div>
    @endforeach
  </div>
</div>
</div>
@endif
</div>
<script src="{{ asset('js/tip.js') }}?v=1" defer></script>
@if ($multi)<script src="{{ asset('js/markets.js') }}?v=2" defer></script>@endif
