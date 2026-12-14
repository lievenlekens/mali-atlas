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
  <div class="cm-months">
    @foreach (__('atlas.months') as $i => $mn)
    @php($st = $sets->get($i + 1))
    @php($inv = $st?->partner_invoice_amount !== null ? (float) $st->partner_invoice_amount : null)
    @php($diff = $inv !== null ? round($inv - $commission['months'][$i], 2) : 0)
    @php($state = $st?->paid_on ? 'paid' : ($st?->partner_invoice_number ? 'invoiced' : 'todo'))
    <div class="cm-m {{ $state }}" tabindex="0" data-tip="{{ $mn }} · {{ __('atlas.commission_calculated') }} {{ $F::eur($commission['months'][$i]) }}{{ $inv !== null ? ' · '.__('atlas.invoice').' '.$F::eur($inv) : '' }}{{ $st?->paid_on ? ' · '.__('atlas.paid_on').' '.$F::date($st->paid_on) : '' }}">
      <span class="mn">{{ $mn }}</span>
      <span class="amt">{{ $F::eur($inv ?? $commission['months'][$i]) }}</span>
      @if (abs($diff) >= 0.5)<span class="df {{ $diff > 0 ? 'neg' : '' }}">{{ $diff > 0 ? '+' : '−' }}{{ $F::eur(abs($diff)) }}</span>@endif
      @if ($st?->partner_invoice_number)<span class="nr">{{ __('atlas.invoice') }} {{ $st->partner_invoice_number }}</span>@endif
      <span class="st">{{ $state === 'paid' ? __('atlas.paid_on').' '.$st->paid_on->format('d/m') : ($state === 'invoiced' ? __('atlas.not_paid') : __('atlas.not_invoiced')) }}</span>
    </div>
    @endforeach
  </div>
</div>
@endif
