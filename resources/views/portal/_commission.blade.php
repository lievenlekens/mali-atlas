@php($F = \App\Support\Format::class)
@if (! empty($commission))
@php($sets = $commission['settlements'])
@php($cmTotal = round(array_sum($commission['months']), 2))
@php($cmInvoiced = round($sets->sum(fn ($x) => (float) $x->partner_invoice_amount), 2))
@php($cmPaid = round($sets->filter(fn ($x) => $x->paid_on)->sum(fn ($x) => (float) ($x->partner_invoice_amount ?? $commission['months'][$x->month - 1])), 2))
@php($cmOpen = round(max(0, $cmInvoiced - $cmPaid), 2))
@php($cmToInvoice = round($cmTotal - $cmInvoiced, 2))
@php($cmDrift = round($sets->filter(fn ($x) => $x->partner_invoice_amount !== null)->sum(fn ($x) => (float) $x->partner_invoice_amount - $commission['months'][$x->month - 1]), 2))
<div class="card v-card" id="commission">
  <div class="v-head"><h2>{{ __('atlas.commission') }}@if ($plan->commission_partner) · {{ $plan->commission_partner }}@endif</h2><span class="muted small">{{ __('atlas.commission_basis', ['pct' => $F::pct($plan->commission_pct)]) }} · {{ $plan->client->vatNote() }}</span></div>
  <div class="cm-kpis cm-kpis5">
    <div><span class="l">{{ __('atlas.commission_total') }}</span><span class="n">{{ $F::eur($cmTotal) }}</span><span class="x">{{ __('atlas.commission_calculated') }}</span></div>
    <div><span class="l">{{ __('atlas.commission_invoiced') }}</span><span class="n">{{ $F::eur($cmInvoiced) }}</span>
      @if (abs($cmDrift) >= 0.5)<span class="x {{ $cmDrift > 0 ? 'neg' : '' }}">{{ $cmDrift > 0 ? __('atlas.commission_over') : __('atlas.commission_under') }}: {{ $F::eur(abs($cmDrift)) }}</span>@endif</div>
    <div><span class="l">{{ __('atlas.commission_paid') }}</span><span class="n">{{ $F::eur($cmPaid) }}</span>
      <span class="v-progress"><span style="width:{{ $cmTotal > 0 ? min(100, $cmPaid / $cmTotal * 100) : 0 }}%"></span></span></div>
    <div><span class="l">{{ __('atlas.commission_open') }}</span><span class="n">{{ $F::eur($cmOpen) }}</span><span class="x">{{ __('atlas.commission_open_hint') }}</span></div>
    <div class="{{ $cmToInvoice < 0 ? 'over' : '' }}"><span class="l">{{ $cmToInvoice < 0 ? __('atlas.commission_over') : __('atlas.commission_to_invoice') }}</span><span class="n">{{ $F::eur(abs($cmToInvoice)) }}</span>
      <span class="x">{{ $cmToInvoice < 0 ? __('atlas.commission_credit_hint') : ($cmDrift >= 0.5 ? __('atlas.commission_after_correction', ['amount' => $F::eur($cmDrift)]) : __('atlas.commission_to_invoice_hint')) }}</span></div>
  </div>
  @php($billed = $sets->filter(fn ($x) => $x->partner_invoice_number || $x->partner_invoice_amount !== null)->sortKeys())
  @php($todo = collect($plan->monthRange())->reject(fn ($m) => $billed->has($m))->filter(fn ($m) => ($commission['months'][$m - 1] ?? 0) > 0)->values())
  @php($M = $plan->localNames())
  @if ($billed->isNotEmpty())
  <div class="scroll"><table class="cm-list">
    <tr><th>{{ __('atlas.month') }}</th><th>{{ ucfirst(__('atlas.invoice')) }}</th><th class="num">{{ __('atlas.commission_invoiced') }}</th><th class="num">{{ ucfirst(__('atlas.commission_calculated')) }}</th><th class="num">{{ __('atlas.difference') }}</th><th>{{ __('atlas.status') }}</th></tr>
    @foreach ($billed as $m => $st)
    @php($inv = $st->partner_invoice_amount !== null ? (float) $st->partner_invoice_amount : null)
    @php($diff = $inv !== null ? round($inv - $commission['months'][$m - 1], 2) : 0)
    <tr><td><strong>{{ ucfirst($M[$m - 1]) }}</strong></td><td>{{ $st->partner_invoice_number ?: '—' }}</td>
      <td class="num">{{ $inv !== null ? $F::eur($inv) : '—' }}</td><td class="num muted">{{ $F::eur($commission['months'][$m - 1]) }}</td>
      <td class="num">@if (abs($diff) >= 0.5)<span class="{{ $diff > 0 ? 'neg' : 'pos' }}">{{ $diff > 0 ? '+' : '−' }}{{ $F::eur(abs($diff)) }}</span>@else<span class="muted">—</span>@endif</td>
      <td>@if ($st->paid_on)<span class="pill paid">{{ __('atlas.paid_on') }} {{ $F::date($st->paid_on) }}</span>@else<span class="pill open">{{ __('atlas.not_paid') }}</span>@endif</td></tr>
    @endforeach
  </table></div>
  @endif
  @if ($todo->isNotEmpty())
  @php($todoCalc = round($todo->sum(fn ($m) => $commission['months'][$m - 1]), 2))
  @php($todoNet = round($todoCalc - $cmDrift, 2))
  @php($period = ucfirst($M[$todo->first() - 1]).($todo->count() > 1 ? ' – '.$M[$todo->last() - 1] : ''))
  <p class="cm-todo">
    @if ($todoNet >= 0)<strong>{{ __('atlas.commission_to_invoice') }} ({{ $period }}): {{ $F::eur($todoNet) }}</strong>
    @else<strong>{{ __('atlas.commission_credit_note') }}: {{ $F::eur(-$todoNet) }}</strong>@endif
    @if (abs($cmDrift) >= 0.5)<span class="cm-calc">{{ $F::eur($todoCalc) }} {{ __('atlas.commission_calculated') }} {{ $cmDrift > 0 ? '−' : '+' }} {{ $F::eur(abs($cmDrift)) }} {{ $cmDrift > 0 ? __('atlas.commission_over_so_far') : __('atlas.commission_under_so_far') }}</span>@endif
  </p>
  @endif
  @php($pct = (float) $plan->commission_pct)
  @php($feeYear = collect($rows)->sum(fn ($r) => (float) $r['placement']->management_fee * count($r['active'])))
  @php($budgetYear = collect($rows)->sum('yearly'))
  @php($mediaYear = round($budgetYear - $feeYear, 2))
  @php($feeText = \App\Support\Format::feeExplain($rows))
  <p class="cm-how"><strong>{{ __('atlas.commission_how') }}</strong>
    @if ($plan->invoice_mode === 'gelijk'){{ __('atlas.commission_how_equal', ['budget' => $F::eur($budgetYear), 'fee' => $F::eur($feeYear).($feeText ? ' ('.$feeText.')' : ''), 'media' => $F::eur($mediaYear), 'pct' => $F::pct($pct), 'year' => $F::eur($cmTotal), 'month' => $F::eur($cmTotal / $plan->monthCount())]) }}
    @else{{ __('atlas.commission_how_spend', ['budget' => $F::eur($budgetYear), 'fee' => $F::eur($feeYear).($feeText ? ' ('.$feeText.')' : ''), 'media' => $F::eur($mediaYear), 'pct' => $F::pct($pct), 'year' => $F::eur($cmTotal)]) }}@endif
  </p>
</div>
@endif
