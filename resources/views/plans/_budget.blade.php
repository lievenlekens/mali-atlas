{{-- Budgettabel per maand. Verwacht: $rows, $plan, $calc, $amounts (bool), $internal (bool). Optioneel: $split (management fee en mediakost tonen; standaard bij $internal). --}}
@php($F = \App\Support\Format::class)
@php($M = $plan->localNames())
@php($split = ($split ?? $internal) && $amounts && array_sum(array_column($rows, 'fee_total')) > 0.005)
@php($palette = ['#007BB0', '#A8822E', '#6A5ACD', '#2E8B6A'])
@php($colors = collect($rows)->pluck('market')->unique('id')->values()->mapWithKeys(fn ($m, $i) => [$m->id => $palette[$i % count($palette)]]))
@php($nowMonth = (($cm = $plan->currentMonth()) ? $cm - 1 : null))
@php($cols = 3 + $plan->monthCount() + ($amounts ? 1 : 0))
@if ($split && count($rows))
@php($yearAll = array_sum(array_column($rows, 'yearly')))
@php($feeAll = array_sum(array_column($rows, 'fee_total')))
@php($mediaAll = array_sum(array_column($rows, 'media_total')))
@php($feeText = \App\Support\Format::feeExplain($rows))
<div class="bt-split">
  <div class="bt-split-n"><span class="l">{{ __('atlas.total_budget') }}</span><strong>{{ $F::eur($yearAll) }}</strong></div>
  <span class="bt-eq" aria-hidden="true">=</span>
  <div class="bt-split-n"><span class="l"><i class="sw media"></i>{{ __('atlas.media_cost') }}</span><strong>{{ $F::eur($mediaAll) }}</strong><span class="x">{{ $F::pct($yearAll > 0 ? $mediaAll / $yearAll * 100 : 0) }}</span></div>
  <span class="bt-eq" aria-hidden="true">+</span>
  <div class="bt-split-n"><span class="l"><i class="sw fee"></i>{{ __('atlas.fee') }}@if ($feeText)<button type="button" class="info" data-tip="{{ $feeText }}" aria-label="{{ __('atlas.fee') }}: {{ $feeText }}">i</button>@endif</span><strong>{{ $F::eur($feeAll) }}</strong><span class="x">{{ $F::pct($yearAll > 0 ? $feeAll / $yearAll * 100 : 0) }}@if ($feeText) · {{ $feeText }}@endif</span></div>
  <div class="bt-bar" role="img" aria-label="{{ __('atlas.media_cost') }} {{ $F::eur($mediaAll) }}, {{ __('atlas.fee') }} {{ $F::eur($feeAll) }}"><span class="media" style="flex:{{ max(0.01, $mediaAll) }}"></span><span class="fee" style="flex:{{ max(0.01, $feeAll) }}"></span></div>
</div>
@endif
<div class="scroll">
<table class="budget bt">
<thead><tr><th>{{ __('atlas.market_channel') }}</th>
@if ($amounts)<th class="num">{{ __('atlas.year') }}@if ($split)<span class="th-sub">{{ __('atlas.media_cost') }} · {{ __('atlas.fee') }}</span>@endif</th>@endif
@foreach ($M as $i => $m)<th class="num mo {{ $nowMonth === $i ? 'now' : '' }}">{{ $m }}</th>@endforeach
<th class="num">{{ __('atlas.views') }}</th><th class="num">{{ __('atlas.clicks') }}</th></tr></thead>
<tbody>
@php($lastMarket = null)
@foreach ($rows as $r)
@php($c = $colors[$r['market']->id])
@if ($lastMarket !== $r['market']->id)
@php($lastMarket = $r['market']->id)
<tr class="market" style="--c:{{ $c }}"><td colspan="{{ $cols }}"><span class="mk-flag">@include('partials.flag', ['name' => $r['market']->name, 'size' => 18, 'color' => $c]){{ $r['market']->name }}</span> <span class="muted">· {{ $F::pct($r['market']->share_pct) }} {{ __('atlas.of_total') }}</span></td></tr>
@endif
@php($rowMax = max($r['months'] ?: [0]) ?: 1)
<tr style="--c:{{ $c }}"><td>{{ $r['placement']->channel }}<span class="ch-sub">{{ $F::pct($r['placement']->share_pct) }}@if ($r['placement']->media_partner) · {{ $r['placement']->media_partner }}@endif</span></td>
@if ($amounts)<td class="num yr">{{ $F::eur($r['yearly']) }}@if ($split)<span class="yr-sub">{{ $F::eur($r['media_total']) }} · {{ $F::eur($r['fee_total']) }}</span>@endif</td>@endif
@foreach ($r['months'] as $i => $v)
@if (! in_array($i + 1, $r['active'], true))<td class="num off">–</td>
@else<td class="num heat {{ $nowMonth === $i ? 'now' : '' }}" style="--h:{{ round($v / $rowMax, 3) }}">@if ($amounts){{ $F::eur($v) }}@else<span class="dot-month" style="opacity:{{ max(0.25, min(1, $calc->season()[$i] / 10)) }}" title="{{ $F::pct($calc->season()[$i]) }} {{ __('atlas.of_year') }}"></span>@endif</td>@endif
@endforeach
<td class="num">{{ $r['impressions'] !== null ? $F::num($r['impressions']) : '—' }}</td>
<td class="num">{{ $r['clicks'] !== null ? $F::num($r['clicks']) : '—' }}</td></tr>
@endforeach
</tbody>
@if ($amounts && count($rows))
@php($mt = array_fill(0, $plan->monthCount(), 0))
@foreach ($rows as $r) @foreach ($r['months'] as $i => $v) @php($mt[$i] += $v) @endforeach @endforeach
<tfoot><tr class="total"><td>{{ __('atlas.total') }}</td><td class="num">{{ $F::eur(array_sum(array_column($rows, 'yearly'))) }}@if ($split)<span class="yr-sub">{{ $F::eur(array_sum(array_column($rows, 'media_total'))) }} · {{ $F::eur(array_sum(array_column($rows, 'fee_total'))) }}</span>@endif</td>
@foreach ($mt as $v)<td class="num">{{ $F::eur($v) }}</td>@endforeach
<td class="num">{{ $F::num(array_sum(array_map(fn ($r) => $r['impressions'] ?? 0, $rows))) }}</td><td class="num">{{ $F::num(array_sum(array_map(fn ($r) => $r['clicks'] ?? 0, $rows))) }}</td></tr></tfoot>
@endif
</table>
</div>
@if (! count($rows))<p class="muted">{{ __('atlas.no_rows') }}</p>@endif
