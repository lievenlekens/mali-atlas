@extends('layouts.app')
@section('title', $plan->name)
@section('content')
@php($F = \App\Support\Format::class)
@if (auth()->user()->isInternal())<div class="flash">Je bekijkt dit plan zoals een beslisser van de klant het ziet. <a href="{{ route('plans.show', $plan) }}">Terug naar het plan</a></div>@endif
<div class="v-hero">
  <div><p class="client">{{ $plan->client->name }}</p><h1>{{ $plan->name }} · {{ $plan->year }}</h1>
  <span class="badge">{{ __('atlas.plan_status')[$plan->status] ?? $plan->status }}</span></div>
  <div class="actions"><a class="btn ghost" href="{{ route('portal.print', $plan) }}" target="_blank">{{ __('atlas.print_pdf') }}</a></div>
</div>
@include('plans._visual', ['rows' => $rows, 'amounts' => $amounts])
@if ($amounts)<p class="vat-note">{{ $plan->client->vatNote() }}</p>@endif
@if (! empty($commission))
@php($cmTotal = array_sum($commission['months']))
@php($cmPaid = collect($commission['months'])->filter(fn ($v, $i) => $commission['settlements']->get($i + 1)?->paid_on)->sum())
<div class="card v-card" id="commission">
  <div class="v-head"><h2>{{ __('atlas.commission') }}@if ($plan->commission_partner) · {{ $plan->commission_partner }}@endif</h2><span class="muted small">{{ __('atlas.commission_basis', ['pct' => $F::pct($plan->commission_pct)]) }} · {{ $plan->client->vatNote() }}</span></div>
  <div class="cm-kpis">
    <div><span class="l">{{ __('atlas.commission_total') }}</span><span class="n">{{ $F::eur($cmTotal) }}</span></div>
    <div><span class="l">{{ __('atlas.commission_paid') }}</span><span class="n">{{ $F::eur($cmPaid) }}</span>
      <span class="v-progress"><span style="width:{{ $cmTotal > 0 ? min(100, $cmPaid / $cmTotal * 100) : 0 }}%"></span></span></div>
    <div><span class="l">{{ __('atlas.commission_open') }}</span><span class="n">{{ $F::eur(max(0, $cmTotal - $cmPaid)) }}</span></div>
    @php($cmInvoiced = $commission['settlements']->sum(fn ($x) => (float) $x->partner_invoice_amount))
    @php($cmToInvoice = round($cmTotal - $cmInvoiced, 2))
    <div><span class="l">{{ $cmToInvoice < 0 ? __('atlas.commission_over') : __('atlas.commission_to_invoice') }}</span><span class="n">{{ $F::eur(abs($cmToInvoice)) }}</span></div>
  </div>
  <div class="cm-months">
    @foreach (__('atlas.months') as $i => $mn)
    @php($st = $commission['settlements']->get($i + 1))
    @php($state = $st?->paid_on ? 'paid' : ($st?->partner_invoice_number ? 'invoiced' : 'todo'))
    <div class="cm-m {{ $state }}" tabindex="0" data-tip="{{ $mn }} · {{ $F::eur($commission['months'][$i]) }}{{ $st?->partner_invoice_number ? ' · '.__('atlas.invoice').' '.$st->partner_invoice_number : '' }}{{ $st?->paid_on ? ' · '.__('atlas.paid_on').' '.$F::date($st->paid_on) : '' }}">
      <span class="mn">{{ $mn }}</span>
      <span class="amt">{{ $F::eur($commission['months'][$i]) }}</span>
      <span class="st">{{ $state === 'paid' ? __('atlas.paid_on').' '.$st->paid_on->format('d/m') : ($state === 'invoiced' ? __('atlas.invoice').' '.$st->partner_invoice_number : __('atlas.not_invoiced')) }}</span>
    </div>
    @endforeach
  </div>
</div>
@endif
@if ($plan->objectives)<div class="card"><h2>{{ __('atlas.objectives') }}</h2><p style="white-space:pre-line;margin:0">{{ $plan->objectives }}</p></div>@endif
@if (count($rows))
<details class="card v-details"><summary>{{ $amounts ? __('atlas.details_table') : __('atlas.details_table_plain') }}</summary>
@include('plans._budget', ['rows' => $rows, 'amounts' => $amounts, 'internal' => false])
</details>
@endif
<div class="grid g2">
@if ($decisions->isNotEmpty())
<div class="card"><h2>{{ __('atlas.decisions') }}</h2>
@foreach ($decisions as $d)<div class="item"><strong>{{ $d->title }}</strong><div class="small muted">{{ $F::date($d->decided_on) }}{{ $d->decided_by ? ' · '.$d->decided_by : '' }}</div>@if ($d->reason)<div>{{ $d->reason }}</div>@endif</div>@endforeach
</div>@endif
@if ($tasks->isNotEmpty())
<div class="card"><h2>{{ __('atlas.tasks') }}</h2>
@foreach ($tasks as $t)<div class="item"><strong>{{ $t->title }}</strong> <span class="badge {{ $t->status === 'klaar' ? 'b-active' : ($t->status === 'bezig' ? 'b-approved' : 'b-draft') }}">{{ __('atlas.task_status')[$t->status] ?? $t->status }}</span>
<div class="small muted">{{ collect([$t->assignee?->name, $t->due_on ? __('atlas.due').' '.$F::date($t->due_on) : null])->filter()->join(' · ') }}</div>@if ($t->description)<div>{{ $t->description }}</div>@endif</div>@endforeach
</div>@endif
</div>
@endsection
