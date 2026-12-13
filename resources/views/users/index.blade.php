@extends('layouts.app')
@section('title', 'Gebruikers')
@section('content')
<div class="head"><div><h1>Gebruikers</h1><p class="sub">Medewerkers van Mali Media en externen. Welke klant iemand ziet, stel je in bij de klant.</p></div></div>
@if (session('new_password'))
<div class="card"><h2>Tijdelijk wachtwoord voor {{ session('new_email') }}</h2><div class="keybox">{{ session('new_password') }}</div><p class="hint">Geef dit veilig door (niet in dezelfde mail als het e-mailadres). Na het inloggen kan de gebruiker het wijzigen.</p></div>
@endif
<div class="card"><h2>Nieuwe gebruiker</h2>
<form method="post" action="{{ route('users.store') }}" class="filters">@csrf
  <input type="text" name="name" placeholder="Naam" required aria-label="Naam">
  <input type="email" name="email" placeholder="E-mailadres" required aria-label="E-mailadres">
  <input type="text" name="organisation" placeholder="Organisatie" aria-label="Organisatie">
  <select name="role" aria-label="Rol">@foreach (\App\Models\User::ROLES as $k => $v)<option value="{{ $k }}" @selected($k === 'extern')>{{ $v }}</option>@endforeach</select>
  <button class="btn gold">Aanmaken</button>
</form></div>
<div class="card"><table><tr><th>Naam</th><th>Rol</th><th>Klanten</th><th>Laatst ingelogd</th><th></th></tr>
@foreach ($users as $u)
<tr><td>{{ $u->name }}<div class="small muted">{{ $u->email }}{{ $u->organisation ? ' · '.$u->organisation : '' }}</div></td>
<td>{{ $u->roleLabel() }}</td>
<td class="small">{{ $u->clients->pluck('name')->join(', ') ?: '—' }}</td>
<td class="small">{{ $u->last_login_at?->format('d-m-Y H:i') ?? 'nog nooit' }}</td>
<td><form method="post" action="{{ route('users.update', $u) }}" class="actions">@csrf @method('put')
  <select name="role" aria-label="Rol">@foreach (\App\Models\User::ROLES as $k => $v)<option value="{{ $k }}" @selected($u->role === $k)>{{ $v }}</option>@endforeach</select>
  <label class="check small"><input type="checkbox" name="reset_password" value="1"> nieuw wachtwoord</label>
  <button class="btn ghost sm">Bewaren</button></form></td></tr>
@endforeach</table></div>
@endsection
