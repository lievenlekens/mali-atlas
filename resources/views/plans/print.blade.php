<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}"><head><meta charset="utf-8"><meta name="robots" content="noindex">
<title>{{ $plan->client->name }} · {{ $plan->name }} {{ $plan->period() }}</title>
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600&display=swap" rel="stylesheet">
<link rel="stylesheet" href="{{ asset('css/app.css') }}?v=33">
<style>body{background:#fff}.wrap{max-width:none;padding:24px}@page{size:A4 landscape;margin:12mm}@media print{.noprint{display:none}}</style>
</head><body class="print" style="--nm:{{ $plan->monthCount() }}"><main class="wrap">
@php($F = \App\Support\Format::class)
<div class="head"><div><span style="display:inline-flex;align-items:center;gap:10px">@include('partials.atlas-mark', ['size' => 30])<span class="logo" style="color:var(--navy)">mali media group<span class="dot">.</span><small style="opacity:.7;font-size:12px;margin-left:8px">atlas</small></span></span>
<h1 style="margin-top:14px">{{ $plan->client->name }} · {{ $plan->name }} {{ $plan->period() }}</h1>
@if ($amounts ?? true)<p class="small">{{ $plan->client->vatNote() }}</p>@endif
<p class="sub">{{ __('atlas.printed_on') }} {{ now()->format('d-m-Y') }}@if ($internal) · <strong style="color:var(--bad)">INTERNE VERSIE, niet doorsturen</strong>@endif</p></div>
<div class="actions noprint"><button class="btn gold" onclick="window.print()">{{ __('atlas.print_save') }}</button></div></div>
@if ($amounts)<p><strong>{{ __('atlas.total_budget') }} {{ $F::eur($plan->total_budget) }}</strong>@foreach ($plan->markets as $m) · {{ $m->name }} {{ $F::eur($plan->total_budget * $m->share_pct / 100) }} ({{ $F::pct($m->share_pct) }})@endforeach</p>@endif
@if ($plan->objectives)<p>{{ $plan->objectives }}</p>@endif
@include('plans._budget', ['rows' => $rows, 'amounts' => $amounts, 'internal' => $internal])
@if ($internal)
@php($in = $calc->internal())
<p class="small">Intern: mediakost {{ $F::eur($in['media']) }} @if ($in['fees'] > 0)· management fees {{ $F::eur($in['fees']) }} @endif· commissie {{ $plan->commission_partner }} {{ $F::eur($in['commission']) }}</p>
@endif
</main></body></html>
