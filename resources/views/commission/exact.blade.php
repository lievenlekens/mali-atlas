@extends('layouts.app')
@section('title', 'Commissiefacturen in Exact')
@section('content')
@php($F = \App\Support\Format::class)
<div class="head"><div><p class="small"><a href="{{ route('plans.show', $plan) }}#commissie">&larr; {{ $plan->name }} · {{ $plan->year }}</a></p>
<h1>Facturen van {{ $search ?: 'de partner' }} in Exact</h1><p class="sub">Inkoopfacturen sinds december {{ $plan->year - 1 }}. Kies bij een factuur de maand waar ze bij hoort.</p></div></div>
@include('partials.messages')
<form method="get" class="filters" style="margin-bottom:16px">
  <input type="text" name="leverancier" value="{{ $search }}" placeholder="Naam leverancier" aria-label="Naam leverancier"><button class="btn ghost">Zoeken</button>
</form>
@if ($error)<div class="errors">{{ $error }}</div>@endif
@if (! $error)
<div class="card">
  @if ($suppliers)<p class="small muted">Leverancier: {{ collect($suppliers)->pluck('Name')->join(', ') }}</p>@endif
  @if (! $invoices)<p class="muted">Geen facturen gevonden.</p>@else
  <table><tr><th>Hun factuurnr.</th><th>Datum</th><th>Omschrijving</th><th class="num">Bedrag excl. btw</th><th>Stand</th><th>Koppelen aan</th></tr>
  @foreach ($invoices as $inv)
  <tr>
    <td><strong>{{ $inv['their_ref'] ?: '—' }}</strong><div class="small muted">boeking {{ $inv['number'] }}</div></td>
    <td>{{ $inv['date']?->format('d-m-Y') }}</td>
    <td class="small">{{ $inv['description'] }}</td>
    <td class="num">{{ $F::eur($inv['amount']) }}</td>
    <td>@if ($inv['open'])<span class="badge b-draft">Nog open</span>@else<span class="badge b-active">Betaald</span>@if ($inv['paid_on'])<div class="small muted">op {{ $inv['paid_on']->format('d-m-Y') }}</div>@endif @endif</td>
    <td>
      @if ($linked->has($inv['id']))<span class="small">Gekoppeld aan {{ \App\Models\Plan::MONTHS[$linked[$inv['id']] - 1] }}</span>@else
      <form method="post" action="{{ route('commission.link', $plan) }}" class="actions">@csrf
        <input type="hidden" name="entry_id" value="{{ $inv['id'] }}"><input type="hidden" name="their_ref" value="{{ $inv['their_ref'] }}"><input type="hidden" name="number" value="{{ $inv['number'] }}">
        <input type="hidden" name="date" value="{{ $inv['date']?->format('Y-m-d') }}"><input type="hidden" name="amount" value="{{ $inv['amount'] }}"><input type="hidden" name="open" value="{{ $inv['open'] ? 1 : 0 }}"><input type="hidden" name="paid_on" value="{{ $inv['paid_on']?->format('Y-m-d') }}">
        <select name="month" aria-label="Maand">@foreach (\App\Models\Plan::MONTHS as $i => $mn)<option value="{{ $i + 1 }}" @selected($inv['date'] && $inv['date']->year == $plan->year && $inv['date']->month == $i + 1)>{{ $mn }}</option>@endforeach</select>
        <button class="btn ghost sm">Koppelen</button>
      </form>@endif
    </td>
  </tr>
  @endforeach</table>
  @endif
</div>
@endif
@endsection
