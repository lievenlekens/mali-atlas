@extends('layouts.app')
@section('title', 'Gebruikers')
@section('content')
<div class="head"><div><h1>Gebruikers</h1><p class="sub">Medewerkers van Mali Media en externen. Welke klant iemand ziet, stel je in bij de klant.</p></div></div>
@if (! $mailReady)
<div class="errors">De mailverzending is nog niet ingesteld. Uitnodigingen worden dus niet gemaild: Atlas toont de link hier, zodat je hem zelf kan doorsturen.</div>
@endif
@if (session('invite_link'))
<div class="card"><h2>Uitnodigingslink voor {{ session('invite_email') }}</h2><div class="keybox">{{ session('invite_link') }}</div><p class="hint">Deze link is 7 dagen geldig. Wie erop klikt, kiest zelf een wachtwoord.</p></div>
@endif
<div class="card"><h2>Nieuwe gebruiker uitnodigen</h2>
<form method="post" action="{{ route('users.store') }}" class="filters">@csrf
  <input type="text" name="name" placeholder="Naam" required aria-label="Naam">
  <input type="email" name="email" placeholder="E-mailadres" required aria-label="E-mailadres">
  <input type="text" name="organisation" placeholder="Organisatie" aria-label="Organisatie">
  <select name="role" aria-label="Rol">@foreach (\App\Models\User::ROLES as $k => $v)<option value="{{ $k }}" @selected($k === 'extern')>{{ $v }}</option>@endforeach</select>
  <select name="language" aria-label="Taal van de uitnodiging"><option value="nl">Nederlands</option><option value="fr">Frans</option><option value="en">Engels</option></select>
  <button class="btn gold">Uitnodigen</button>
</form>
<p class="hint">De persoon krijgt een mail in de gekozen taal en kiest zelf een wachtwoord. Daarna geef je toegang bij de klant.</p></div>
<div class="card"><table><tr><th>Naam</th><th>Rol</th><th>Klanten</th><th>Status</th><th></th></tr>
@foreach ($users as $u)
<tr><td>{{ $u->name }}<div class="small muted">{{ $u->email }}{{ $u->organisation ? ' · '.$u->organisation : '' }}</div></td>
<td>{{ $u->roleLabel() }}</td>
<td class="small">{{ $u->clients->pluck('name')->join(', ') ?: '—' }}</td>
<td class="small">@if ($u->last_login_at)<span class="badge b-active">Actief</span> {{ $u->last_login_at->format('d-m-Y') }}@elseif ($u->invited_at)<span class="badge b-draft">Uitgenodigd</span> {{ $u->invited_at->format('d-m-Y') }}@else<span class="badge b-cancelled">Nog niet uitgenodigd</span>@endif</td>
<td><div class="actions">
  <form method="post" action="{{ route('users.update', $u) }}" class="actions">@csrf @method('put')
    <select name="role" aria-label="Rol">@foreach (\App\Models\User::ROLES as $k => $v)<option value="{{ $k }}" @selected($u->role === $k)>{{ $v }}</option>@endforeach</select>
    <select name="language" aria-label="Taal">@foreach (['nl' => 'NL', 'fr' => 'FR', 'en' => 'EN'] as $k => $v)<option value="{{ $k }}" @selected($u->language === $k)>{{ $v }}</option>@endforeach</select>
    <button class="btn ghost sm">Bewaren</button></form>
  @if ($u->id !== auth()->id())<form method="post" action="{{ route('users.invite', $u) }}">@csrf<button class="btn ghost sm">{{ $u->last_login_at ? 'Nieuwe link' : 'Opnieuw uitnodigen' }}</button></form>@endif
</div></td></tr>
@endforeach</table></div>
@endsection
