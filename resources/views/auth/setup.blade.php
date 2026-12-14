<!DOCTYPE html>
<html lang="nl"><head>
<link rel="icon" href="/favicon.svg?v=2" type="image/svg+xml"><link rel="apple-touch-icon" href="/apple-touch-icon.png?v=2"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex">
<title>Eerste beheerder · Atlas</title>
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600&display=swap" rel="stylesheet">
<link rel="stylesheet" href="{{ asset('css/app.css') }}?v=19"></head>
<body><div class="center"><div class="panel">
  @include('partials.atlas-logo')
  <h1>Eerste beheerder</h1><p class="sub">Er is nog geen beheerder. Maak je eigen account aan; deze pagina verdwijnt daarna.</p>
  @include('partials.messages')
  <form method="post" action="{{ route('setup') }}">@csrf
    <div class="field"><label>Naam</label><input type="text" name="name" value="{{ old('name') }}" required autofocus></div>
    <div class="field"><label>E-mailadres</label><input type="email" name="email" value="{{ old('email') }}" required autocomplete="username"></div>
    <div class="field"><label>Wachtwoord (minstens 12 tekens)</label><input type="password" name="password" required autocomplete="new-password"></div>
    <div class="field"><label>Herhaal wachtwoord</label><input type="password" name="password_confirmation" required autocomplete="new-password"></div>
    <button class="btn gold" style="width:100%;justify-content:center">Account aanmaken</button>
  </form>
</div></div></body></html>
