@extends('layouts.app')
@section('title', $client->name)
@section('content')
@php(\App\Support\Format::class)
<div class="head"><div><h1>{{ $client->name }}</h1><p class="sub">Dossier · taal {{ strtoupper($client->language) }} · {{ $client->vat_regime === 'be' ? 'bedragen excl. btw (21%)' : ($client->vat_regime === 'eu' ? 'btw verlegd' : 'geen btw (buiten EU)') }}</p></div></div>

<div class="grid g2">
<div class="card"><h2>Plannen</h2>
@if ($client->plans->isEmpty())<p class="muted">Nog geen plannen.</p>@else
<table><tr><th>Plan</th><th>Jaar</th><th class="num">Budget</th><th>Status</th><th>Klant ziet het</th></tr>
@foreach ($client->plans as $p)
<tr><td><a href="{{ route('plans.show', $p) }}">{{ $p->name }}</a></td><td>{{ $p->period() }}</td><td class="num">{{ \App\Support\Format::eur($p->total_budget) }}</td>
<td><span class="badge b-{{ $p->status }}">{{ \App\Models\Plan::STATUSES[$p->status] }}</span></td>
<td>@if ($p->isShared())<span class="badge b-active">Gedeeld</span>@else<span class="badge b-cancelled">Intern</span>@endif</td></tr>
@endforeach</table>@endif
@if ($canManage)
<h2 style="margin-top:22px">Nieuw plan</h2>
<form method="post" action="{{ route('plans.store', $client) }}" class="filters">@csrf
  <input type="text" name="name" placeholder="Naam, bv. Jaarplan Benelux" required style="min-width:220px">
  <select name="start_month" aria-label="Startmaand">@foreach (\App\Models\Plan::MONTHS as $mi => $mn)<option value="{{ $mi + 1 }}" @selected(1 === $mi + 1)>{{ $mn }}</option>@endforeach</select>
  <input type="number" name="year" value="{{ now()->year + (now()->month >= 10 ? 1 : 0) }}" min="2020" max="2100" style="width:100px" aria-label="Startjaar">
  <input type="number" name="month_count" value="12" min="1" max="24" style="width:90px" aria-label="Aantal maanden" title="Aantal maanden">
  <input type="number" name="total_budget" placeholder="Totaalbudget in euro" step="0.01" min="0" required style="width:190px" aria-label="Totaalbudget">
  <button class="btn gold">Plan aanmaken</button>
</form>
@endif
</div>

<div class="card"><h2>Wie heeft toegang</h2>
<p class="small muted">Standaard ziet een klant niets. Ze zien een plan pas als het gedeeld is, en alleen wat hun rol toelaat.</p>
<table><tr><th>Naam</th><th>Rol</th><th>Tot</th><th></th></tr>
@forelse ($client->users->sortBy('name') as $u)
<tr><td>{{ $u->name }}<div class="small muted">{{ $u->email }}{{ $u->organisation ? ' · '.$u->organisation : '' }}</div></td>
<td>{{ \App\Models\Client::ACCESS_ROLES[$u->pivot->access_role] ?? $u->pivot->access_role }}</td>
<td>{{ $u->pivot->expires_on ? \App\Support\Format::date($u->pivot->expires_on) : '—' }}</td>
<td class="right">@if ($canManage)<form method="post" action="{{ route('clients.detach', [$client, $u]) }}">@csrf @method('delete')<button class="btn danger sm">Intrekken</button></form>@endif</td></tr>
@empty<tr><td colspan="4" class="muted">Nog niemand.</td></tr>@endforelse
</table>
@if ($canManage)
<form method="post" action="{{ route('clients.attach', $client) }}" class="filters" style="margin-top:14px">@csrf
  <select name="user_id" required aria-label="Gebruiker"><option value="">Kies gebruiker</option>@foreach ($users as $u)<option value="{{ $u->id }}">{{ $u->name }} ({{ $u->isInternal() ? 'Mali Media' : ($u->organisation ?: 'extern') }})</option>@endforeach</select>
  <select name="access_role" aria-label="Rol">@foreach (\App\Models\Client::ACCESS_ROLES as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select>
  <input type="date" name="expires_on" aria-label="Toegang tot (optioneel)" title="Toegang tot (optioneel)">
  <button class="btn">Toegang geven</button>
</form>
@if (auth()->user()->isAdmin())<p class="hint">Staat de persoon er nog niet tussen? Maak eerst een account aan bij <a href="{{ route('users.index') }}">Gebruikers</a>.</p>@endif
@endif
</div>
</div>

@if ($canManage)
<div class="card"><h2>Logo van de klant</h2>
<p class="small muted">Staat bovenaan in de omgeving van de klant, met "powered by atlas". PNG, JPG of WebP, liefst met transparante achtergrond.</p>
<div class="actions">
  @if ($client->logo_path)<span class="logo-preview"><img src="{{ route('clients.logo.show', $client) }}" alt="Logo {{ $client->name }}"></span>@endif
  <form method="post" action="{{ route('clients.logo', $client) }}" enctype="multipart/form-data" class="actions">@csrf
    <input type="file" name="logo" accept=".png,.jpg,.jpeg,.webp" required aria-label="Logo kiezen"><button class="btn">Logo opladen</button></form>
  @if ($client->logo_path)<form method="post" action="{{ route('clients.logo', $client) }}">@csrf<input type="hidden" name="remove" value="1"><button class="btn ghost sm">Verwijderen</button></form>@endif
</div></div>
<div class="card"><h2>Interne notities</h2>
<form method="post" action="{{ route('clients.update', $client) }}">@csrf @method('put')
  <div class="grid g2"><div class="field"><label>Naam</label><input type="text" name="name" value="{{ $client->name }}" required></div>
  <div class="field"><label>Taal</label><select name="language">@foreach (['nl' => 'Nederlands', 'fr' => 'Frans', 'en' => 'Engels'] as $k => $v)<option value="{{ $k }}" @selected($client->language === $k)>{{ $v }}</option>@endforeach</select></div></div>
  <div class="grid g3">
    <div class="field"><label>Land (2 letters, bv. BE, MT, NL)</label><input type="text" name="country" value="{{ $client->country }}" maxlength="2" style="text-transform:uppercase"></div>
    <div class="field"><label>Btw-nummer</label><input type="text" name="vat_number" value="{{ $client->vat_number }}" placeholder="bv. MT12345678"></div>
    <div class="field"><label>Btw</label><select name="vat_regime">@foreach (\App\Models\Client::VAT_REGIMES as $k => $v)<option value="{{ $k }}" @selected(($client->vat_regime ?: 'be') === $k)>{{ $v['label'] }}</option>@endforeach</select></div>
  </div>
  <p class="small muted" style="margin-top:-4px">Alle bedragen in Atlas zijn zonder btw. Dit bepaalt welke zin de klant bij de bedragen ziet, en of Atlas intern ook het bedrag incl. btw toont.</p>
  <div class="field"><label>Notities (nooit zichtbaar voor de klant)</label><textarea name="notes" style="font-family:inherit;min-height:90px">{{ $client->notes }}</textarea></div>
  <button class="btn">Bewaren</button>
</form></div>
@endif
@endsection
