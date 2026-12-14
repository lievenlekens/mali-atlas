<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
<link rel="icon" href="/favicon.svg" type="image/svg+xml"><link rel="icon" href="/favicon.ico" sizes="any"><link rel="apple-touch-icon" href="/apple-touch-icon.png">
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex">
<title>@yield('title', 'Atlas') · Mali Media Group</title>
<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600&display=swap" rel="stylesheet">
<link rel="stylesheet" href="{{ asset('css/app.css') }}?v=11">
</head>
<body>
@php($me = auth()->user())
<header class="topbar">
  <a class="logo" href="{{ route('home') }}">mali media group<span class="dot">.</span><small>atlas</small></a>
  <nav class="nav">
    @if ($me->isInternal())
    <a href="{{ route('clients.index') }}" class="{{ request()->routeIs('clients.*', 'plans.*') ? 'on' : '' }}">Klanten</a>
    <a href="{{ route('portal.home') }}" class="{{ request()->routeIs('portal.*') ? 'on' : '' }}">Klantweergave</a>
    @if ($me->isAdmin())<a href="{{ route('users.index') }}" class="{{ request()->routeIs('users.*') ? 'on' : '' }}">Gebruikers</a><a href="{{ route('exact.index') }}" class="{{ request()->routeIs('exact.*') ? 'on' : '' }}">Exact Online</a>@endif
    @else
    <a href="{{ route('portal.home') }}" class="on">{{ __('atlas.my_plans') }}</a>
    @endif
  </nav>
  <div class="user">
    <a href="{{ route('password') }}">{{ $me->name }}</a>
    <form method="post" action="{{ route('logout') }}" style="margin:0">@csrf<button class="btn ghost sm" style="background:transparent;border-color:rgba(255,255,255,.25);color:#cfd8de">{{ __('atlas.sign_out') }}</button></form>
  </div>
</header>
<main class="wrap">
  @include('partials.messages')
  @yield('content')
</main>
</body>
</html>
