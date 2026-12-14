{{-- Budgettabel. Verwacht: $rows, $plan, $calc, $amounts (bool), $internal (bool) --}}
@php($F = \App\Support\Format::class)
@php($M = __('atlas.months'))
<div class="scroll">
<table class="budget">
<tr><th>{{ __('atlas.market_channel') }}</th><th class="num">{{ __('atlas.share') }}</th>
@if ($amounts)<th class="num">{{ __('atlas.year') }}</th>@endif
@foreach ($M as $m)<th class="num">{{ $m }}</th>@endforeach
@if ($internal)<th class="num intern">{{ __('atlas.fee') }}</th><th class="num intern">{{ __('atlas.media_cost') }}</th>@endif
<th class="num">{{ __('atlas.views') }}</th><th class="num">{{ __('atlas.clicks') }}</th></tr>
@php($lastMarket = null)
@foreach ($rows as $r)
@if ($lastMarket !== $r['market']->id)
@php($lastMarket = $r['market']->id)
<tr class="market"><td colspan="{{ 3 + 12 + ($amounts ? 1 : 0) + ($internal ? 2 : 0) + 1 }}">{{ $r['market']->name }} <span class="muted">· {{ $F::pct($r['market']->share_pct) }} {{ __('atlas.of_total') }}</span></td></tr>
@endif
<tr><td>{{ $r['placement']->channel }}@if ($r['placement']->media_partner)<div class="small muted">{{ $r['placement']->media_partner }}</div>@endif</td>
<td class="num">{{ $F::pct($r['placement']->share_pct) }}</td>
@if ($amounts)<td class="num"><strong>{{ $F::eur($r['yearly']) }}</strong></td>@endif
@foreach ($r['months'] as $i => $v)
@if (! in_array($i + 1, $r['active'], true))<td class="num off">–</td>
@else<td class="num">@if ($amounts){{ $F::eur($v) }}@else<span class="dot-month" style="opacity:{{ max(0.25, min(1, $calc->season()[$i] / 10)) }}" title="{{ $F::pct($calc->season()[$i]) }} {{ __('atlas.of_year') }}"></span>@endif</td>@endif
@endforeach
@if ($internal)<td class="num intern">{{ $F::eur($r['fee_total']) }}</td><td class="num intern">{{ $F::eur($r['media_total']) }}</td>@endif
<td class="num">{{ $r['impressions'] !== null ? $F::num($r['impressions']) : '—' }}</td>
<td class="num">{{ $r['clicks'] !== null ? $F::num($r['clicks']) : '—' }}</td></tr>
@endforeach
@if ($amounts && count($rows))
@php($mt = array_fill(0, 12, 0))
@foreach ($rows as $r) @foreach ($r['months'] as $i => $v) @php($mt[$i] += $v) @endforeach @endforeach
<tr class="total"><td>{{ __('atlas.total') }}</td><td></td><td class="num">{{ $F::eur(array_sum(array_column($rows, 'yearly'))) }}</td>
@foreach ($mt as $v)<td class="num">{{ $F::eur($v) }}</td>@endforeach
@if ($internal)<td class="num intern">{{ $F::eur(array_sum(array_column($rows, 'fee_total'))) }}</td><td class="num intern">{{ $F::eur(array_sum(array_column($rows, 'media_total'))) }}</td>@endif
<td class="num">{{ $F::num(array_sum(array_map(fn ($r) => $r['impressions'] ?? 0, $rows))) }}</td><td class="num">{{ $F::num(array_sum(array_map(fn ($r) => $r['clicks'] ?? 0, $rows))) }}</td></tr>
@endif
</table>
</div>
@if (! count($rows))<p class="muted">{{ __('atlas.no_rows') }}</p>@endif
