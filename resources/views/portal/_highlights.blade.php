{{-- Hoogtepunten van de laatste maand (door het team nagelezen) en de vergelijking met de markt. --}}
@php($F = \App\Support\Format::class)
@php($M = __('atlas.months'))
@php($bmMonth = $benchmarks->max('month'))
@php($bm = $bmMonth ? $benchmarks->where('month', $bmMonth)->values() : collect())
@if ($highlight || $bm->isNotEmpty())
<div class="hl-row">
  @if ($highlight)
  <div class="card hl">
    <div class="v-head"><h2>{{ __('atlas.highlights_title', ['month' => __('atlas.months_long')[$highlight->month - 1]]) }}</h2></div>
    <ul class="hl-list">@foreach ($highlight->lines() as $l)<li>@include('partials.atlas-mark', ['size' => 16, 'color' => '#013047']){{ $l }}</li>@endforeach</ul>
  </div>
  @endif
  @if ($bm->isNotEmpty())
  <div class="card bm">
    <div class="v-head"><h2>{{ __('atlas.benchmark_title') }}</h2><span class="muted small">{{ __('atlas.months_long')[$bmMonth - 1] }}</span></div>
    <div class="bm-list">
      @foreach ($bm as $b)
      @php($fmt = fn ($v) => $v === null ? '—' : ($b->metric === 'ctr' ? $F::pct($v) : $F::eur($v, 2)))
      @php($max = max($b->market ?? 0, $b->value ?? 0) ?: 1)
      <div class="bm-row">
        <span class="bm-name">{{ $b->channel }}<em>{{ strtoupper($b->metric) }}</em></span>
        <span class="bm-bars">
          <span class="bm-bar us {{ $b->better() ? 'pos' : 'neg' }}" style="width:{{ round(($b->value ?? 0) / $max * 100, 1) }}%"></span>
          <span class="bm-bar mkt" style="width:{{ round(($b->market ?? 0) / $max * 100, 1) }}%"></span>
        </span>
        <span class="bm-val"><strong>{{ $fmt($b->value) }}</strong><em>{{ __('atlas.benchmark_market') }} {{ $fmt($b->market) }}</em></span>
      </div>
      @endforeach
    </div>
    <p class="v-note">{{ __('atlas.benchmark_note') }}</p>
  </div>
  @endif
</div>
@endif
