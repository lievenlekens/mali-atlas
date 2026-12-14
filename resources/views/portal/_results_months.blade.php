{{-- Resultaten per maand en per kanaal. Verwacht $rows, $results, $plan. Geen budgetten of kosten, wel CPM en CPC. --}}
@php($F = \App\Support\Format::class)
@php($M = $plan->localNames())
@php($byKey = $results->keyBy(fn ($x) => $x->placement_id.'-'.$x->month))
@php($exp = collect($rows)->mapWithKeys(fn ($r) => [$r['placement']->id => \App\Services\BudgetCalculator::expectedByMonth($r)]))
@php($metrics = ['impressions' => __('atlas.views'), 'clicks' => __('atlas.clicks'), 'reach' => __('atlas.reach'), 'cpm' => 'CPM', 'cpc' => 'CPC'])
@php($has = fn ($f) => $results->contains(fn ($x) => $x->$f !== null && $x->$f > 0))
@if ($results->isNotEmpty())
<div class="card v-card rm" data-rm>
  <div class="v-head"><h2>{{ __('atlas.results_per_month') }}</h2>
    <div class="seg" role="group" aria-label="{{ __('atlas.results_per_month') }}">
      @foreach ($metrics as $f => $label)@if ($has($f))<button type="button" data-metric="{{ $f }}" aria-pressed="{{ $loop->first ? 'true' : 'false' }}">{{ $label }}</button>@endif @endforeach
    </div>
  </div>
  @foreach ($metrics as $f => $label)
  @if ($has($f))
  <div class="scroll rm-table" data-metric-panel="{{ $f }}" @unless ($loop->first) hidden @endunless>
  <table class="budget rm-grid">
    <tr><th>{{ __('atlas.market_channel') }}</th>@foreach ($M as $m)<th class="num">{{ $m }}</th>@endforeach<th class="num">{{ in_array($f, ['cpm', 'cpc'], true) ? __('atlas.average') : __('atlas.total') }}</th>@if (in_array($f, ['cpm', 'cpc'], true))<th class="num">{{ __('atlas.planned') }}</th>@endif</tr>
    @php($lastMarket = null)
    @foreach ($rows as $r)
    @php($pid = $r['placement']->id)
    @php($mine = $results->where('placement_id', $pid)->filter(fn ($x) => $x->$f !== null && $x->$f > 0))
    @if ($mine->isNotEmpty())
    @if ($lastMarket !== $r['market']->id)@php($lastMarket = $r['market']->id)<tr class="market"><td colspan="{{ 14 + (in_array($f, ['cpm', 'cpc'], true) ? 1 : 0) }}"><span class="mk-flag">@include('partials.flag', ['name' => $r['market']->name, 'size' => 18]){{ $r['market']->name }}</span></td></tr>@endif
    @php($plannedRate = in_array($f, ['cpm', 'cpc'], true) ? (float) $r['placement']->$f : 0)
    <tr><td>{{ $r['placement']->channel }}</td>
    @for ($i = 1; $i <= $plan->monthCount(); $i++)
      @php($x = $byKey[$pid.'-'.$i] ?? null)
      @php($v = $x?->$f)
      @if (! $v)<td class="num off">–</td>
      @else
        @php($want = $f === 'impressions' ? ($exp[$pid][$i]['views'] ?? null) : ($f === 'clicks' ? ($exp[$pid][$i]['clicks'] ?? null) : ($plannedRate ?: null)))
        @php($good = $want ? (in_array($f, ['cpm', 'cpc'], true) ? $v <= $want * 1.005 : $v >= $want * 0.995) : null)
        <td class="num"><span class="rm-v">{{ in_array($f, ['cpm', 'cpc'], true) ? $F::eur($v, 2) : $F::num($v) }}</span>@if ($want && $f !== 'reach')<span class="rm-p {{ $good ? 'pos' : 'neg' }}" title="{{ __('atlas.expected') }} {{ in_array($f, ['cpm', 'cpc'], true) ? $F::eur($want, 2) : $F::num($want) }}">{{ $F::diffPct($v, $want) }}</span>@endif</td>
      @endif
    @endfor
    @if (in_array($f, ['cpm', 'cpc'], true))
      @php($wf = $f === 'cpm' ? 'impressions' : 'clicks')
      @php($tw = $mine->sum($wf))
      @php($avg = $tw > 0 ? $mine->sum(fn ($x) => $x->$f * $x->$wf) / $tw : $mine->avg($f))
      <td class="num"><strong class="rm-v">{{ $F::eur($avg, 2) }}</strong>@if ($plannedRate)<span class="rm-p {{ $avg <= $plannedRate * 1.005 ? 'pos' : 'neg' }}">{{ $F::diffPct($avg, $plannedRate) }}</span>@endif</td><td class="num muted">{{ $plannedRate ? $F::eur($plannedRate, 2) : '—' }}</td>
    @elseif ($f === 'reach')<td class="num muted" title="{{ __('atlas.reach_hint') }}">—</td>
    @else
      @php($wantSum = $mine->sum(fn ($x) => $exp[$pid][$x->month][$f === 'impressions' ? 'views' : 'clicks'] ?? 0))
      <td class="num"><strong class="rm-v">{{ $F::num($mine->sum($f)) }}</strong>@if ($wantSum > 0)<span class="rm-p {{ $mine->sum($f) >= $wantSum * 0.995 ? 'pos' : 'neg' }}" title="{{ __('atlas.expected') }} {{ $F::num($wantSum) }}">{{ $F::diffPct($mine->sum($f), $wantSum) }}</span>@endif</td>@endif
    </tr>
    @endif
    @endforeach
  </table>
  </div>
  @endif
  @endforeach
  <p class="v-note">{{ __('atlas.results_month_note') }}</p>
</div>
<script>document.querySelectorAll('[data-rm]').forEach(function (c) { c.querySelectorAll('[data-metric]').forEach(function (b) { b.addEventListener('click', function () {
  c.querySelectorAll('[data-metric]').forEach(function (x) { x.setAttribute('aria-pressed', x === b ? 'true' : 'false'); });
  c.querySelectorAll('[data-metric-panel]').forEach(function (p) { p.hidden = p.dataset.metricPanel !== b.dataset.metric; });
}); }); });</script>
@endif
