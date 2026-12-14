{{-- Resultaten naast het plan. Alleen bevestigde cijfers; kosten zijn intern en staan hier nooit. --}}
@php($F = \App\Support\Format::class)
@php($M = __('atlas.months'))
@php($months = $results->pluck('month')->unique()->sort()->values())
@if ($months->isNotEmpty() || $reports->isNotEmpty())
@php($exp = collect($rows)->mapWithKeys(fn ($r) => [$r['placement']->id => \App\Services\BudgetCalculator::expectedByMonth($r)]))
{{-- Verwacht telt alleen de kanalen en maanden waarvoor een rapport verwerkt is, zodat de vergelijking eerlijk is --}}
@php($sumExp = fn ($field, $pid = null) => $results->filter(fn ($x) => $pid === null || $x->placement_id === $pid)->sum(fn ($x) => $exp[$x->placement_id][$x->month][$field] ?? 0))
@php($sumRes = fn ($field, $pid = null) => $results->filter(fn ($x) => $pid === null || $x->placement_id === $pid)->sum($field))
<div class="card v-card" id="results">
  <div class="v-head"><h2>{{ __('atlas.results') }}</h2>@if ($months->isNotEmpty())<span class="muted small">{{ __('atlas.results_until', ['month' => $M[$months->last() - 1].' '.$plan->year]) }}</span>@endif</div>
  @if ($months->isNotEmpty())
  <div class="cm-kpis">
    @foreach (['impressions' => ['views', 'atlas.views_achieved'], 'clicks' => ['clicks', 'atlas.clicks_achieved']] as $field => [$key, $label])
    @php($got = $sumRes($field))
    @php($want = $sumExp($key))
    @if ($got || $want)
    <div><span class="l">{{ __($label) }}</span><span class="n">{{ $F::num($got) }}</span>
      @if ($want > 0)<span class="v-progress res"><span style="width:{{ min(100, $got / $want * 100) }}%"></span></span>
      <span class="x {{ $got >= $want * 0.995 ? 'pos' : '' }}">{{ __('atlas.vs_expected', ['pct' => $F::diffPct($got, $want), 'n' => $F::num($want)]) }}</span>@endif</div>
    @endif
    @endforeach
    @if ($reach = $sumRes('reach'))<div><span class="l">{{ __('atlas.reach') }}</span><span class="n">{{ $F::num($reach) }}</span><span class="x">{{ __('atlas.reach_hint') }}</span></div>@endif
  </div>
  <div class="res-legend"><span><i class="pos"></i>{{ __('atlas.legend_above') }}</span><span><i class="neg"></i>{{ __('atlas.legend_below') }}</span><span><i class="mk"></i>{{ __('atlas.legend_expected') }}</span></div>
  <div class="res-split">
    @foreach ($rows as $r)
    @php($pid = $r['placement']->id)
    @php($field = $sumExp('views', $pid) > 0 || $sumRes('impressions', $pid) ? 'impressions' : 'clicks')
    @php($got = $sumRes($field, $pid))
    @php($want = $sumExp($field === 'impressions' ? 'views' : 'clicks', $pid))
    @if ($got)
    @php($pct = $want > 0 ? $got / $want * 100 : null)
    <div class="res-row" tabindex="0" data-tip="{{ $r['placement']->channel }} · {{ $F::num($got) }} {{ $field === 'impressions' ? __('atlas.views') : __('atlas.clicks') }}{{ $want ? ' · '.__('atlas.expected').' '.$F::num($want) : '' }}">
      <span class="name">{{ $r['placement']->channel }}<em>{{ $r['market']->name }}</em></span>
      @php($scale = max($got, $want) ?: 1)
      <span class="track"><span class="got {{ $pct === null ? '' : ($pct >= 99.5 ? 'pos' : 'neg') }}" style="width:{{ round($got / $scale * 100, 2) }}%"></span>@if ($want > 0)<span class="mark" style="left:{{ round($want / $scale * 100, 2) }}%"></span>@endif</span>
      <span class="val">{{ $F::num($got) }}<em>{{ $want > 0 ? $F::diffPct($got, $want) : '' }} {{ mb_strtolower($field === 'impressions' ? __('atlas.views') : __('atlas.clicks')) }}</em></span>
    </div>
    @endif
    @endforeach
  </div>
  <p class="v-note">{{ __('atlas.results_note') }}</p>
  @endif
  @if ($reports->isNotEmpty())
  <div class="res-reports"><strong>{{ __('atlas.reports') }}</strong>
    @foreach ($reports as $rep)<a href="{{ route('reports.download', $rep) }}">{{ $rep->title }} <span class="muted small">· {{ $M[$rep->month - 1] }} · {{ strtoupper($rep->extension()) }}</span></a>@endforeach
  </div>
  @endif
</div>
@endif
