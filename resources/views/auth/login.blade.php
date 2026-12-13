<!DOCTYPE html>
<html lang="nl"><head>
<link rel="icon" href="/favicon.svg" type="image/svg+xml"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex">
<title>Inloggen · Atlas · Mali Media Group</title>
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600&display=swap" rel="stylesheet">
<link rel="stylesheet" href="{{ asset('css/app.css') }}?v=2"></head>
<body><div class="center"><div class="panel">
  <span class="logo">mali media group<span class="dot">.</span></span>
  <h1>Atlas</h1><p class="sub">Je marketingplannen, budgetten en afspraken op één plek.</p>
  @include('partials.messages')
  <form method="post" action="{{ url('/login') }}">@csrf
    <div class="field"><label for="email">E-mailadres</label><input type="email" id="email" name="email" value="{{ old('email') }}" required autofocus autocomplete="username"></div>
    <div class="field"><label for="password">Wachtwoord</label><input type="password" id="password" name="password" required autocomplete="current-password"></div>
    <div class="field"><label class="check"><input type="checkbox" name="remember" value="1"> Ingelogd blijven</label></div>
    <button class="btn gold" style="width:100%;justify-content:center">Inloggen</button>
  </form>
</div></div></body></html>
