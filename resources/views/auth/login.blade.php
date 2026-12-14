<!DOCTYPE html>
<html lang="en"><head>
<link rel="icon" href="/favicon.svg?v=2" type="image/svg+xml"><link rel="apple-touch-icon" href="/apple-touch-icon.png?v=2"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex">
<title>Sign in · Atlas · Mali Media Group</title>
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600&display=swap" rel="stylesheet">
<link rel="stylesheet" href="{{ asset('css/app.css') }}?v=25"></head>
<body><div class="center"><div class="panel">
  @include('partials.atlas-logo')
  <p class="sub">Your marketing plans, budgets and agreements in one place.</p>
  @include('partials.messages')
  <form method="post" action="{{ url('/login') }}">@csrf
    <div class="field"><label for="email">Email address</label><input type="email" id="email" name="email" value="{{ old('email') }}" required autofocus autocomplete="username"></div>
    <div class="field"><label for="password">Password</label><input type="password" id="password" name="password" required autocomplete="current-password"></div>
    <div class="field"><label class="check"><input type="checkbox" name="remember" value="1"> Keep me signed in</label></div>
    <button class="btn gold" style="width:100%;justify-content:center">Sign in</button>
  </form>
  <p class="small" style="margin:16px 0 0;text-align:center"><a href="{{ route('password.request') }}">Forgot your password?</a></p>
</div></div></body></html>
