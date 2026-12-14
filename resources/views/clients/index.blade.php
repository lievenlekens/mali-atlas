@extends('layouts.app')
@section('title', 'Klanten')
@section('content')
<div class="head"><div><h1>Klanten</h1><p class="sub">Elke klant heeft één dossier met zijn plannen, budgetten, beslissingen en taken.</p></div></div>
@if (in_array(auth()->user()->role, ['beheerder', 'accountmanager']))
<div class="card"><h2>Nieuwe klant</h2>
<form method="post" action="{{ route('clients.store') }}" class="filters">@csrf
  <input type="text" name="name" placeholder="Naam van de klant" required style="min-width:280px">
  <select name="language"><option value="nl">Nederlands</option><option value="fr">Frans</option><option value="en">Engels</option></select>
  <select name="vat_regime" aria-label="Btw">@foreach (\App\Models\Client::VAT_REGIMES as $k => $v)<option value="{{ $k }}">{{ $k === 'be' ? 'België (21% btw)' : ($k === 'eu' ? 'EU (btw verlegd)' : 'Buiten EU (geen btw)') }}</option>@endforeach</select>
  <button class="btn gold">Klant aanmaken</button>
</form></div>
@endif
<div class="card"><h2>Overzicht</h2>
@if ($clients->isEmpty())<p class="muted">Nog geen klanten.</p>@else
<table><tr><th>Klant</th><th>Taal</th><th class="num">Plannen</th></tr>
@foreach ($clients as $c)
<tr><td><a href="{{ route('clients.show', $c) }}">{{ $c->name }}</a></td><td>{{ strtoupper($c->language) }}</td><td class="num">{{ $c->plans_count }}</td></tr>
@endforeach</table>@endif
</div>
@endsection
