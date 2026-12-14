{{-- Stand van zaken bovenaan het overzicht: wat er tot nu gehaald is tegenover het plan. Alleen bevestigde cijfers. --}}
@php($F = \App\Support\Format::class)
@php($M = $plan->localNames())
@if ($results->isNotEmpty())
@php($exp = collect($rows)->mapWithKeys(fn ($r) => [$r['placement']->id => \App\Services\BudgetCalculator::expectedByMonth($r)]))
@php($last = $results->max('month'))
<a class="status-strip" href="#resultaten">
  <span class="st-when">@include('partials.atlas-mark', ['size' => 22, 'color' => '#013047', 'class' => 'st-globe']){{ __('atlas.status_until', ['month' => $M[$last - 1].' '.$plan->calendar($last)[0]]) }}</span>
  @foreach (['impressions' => ['views', 'atlas.views'], 'clicks' => ['clicks', 'atlas.clicks']] as $f => [$k, $label])
    @php($got = $results->sum($f))
    @php($want = $results->sum(fn ($x) => $exp[$x->placement_id][$x->month][$k] ?? 0))
    @if ($got)<span class="st-m"><span class="st-l">{{ __($label) }}</span><strong>{{ $F::num($got) }}</strong>@if ($want > 0)<em class="{{ $got >= $want * 0.995 ? 'pos' : 'neg' }}">{{ $F::diffPct($got, $want) }}</em>@endif</span>@endif
  @endforeach
  <span class="st-go">{{ __('atlas.status_open') }}</span>
</a>
@endif
