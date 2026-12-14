<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
<link rel="icon" href="/favicon.svg?v=2" type="image/svg+xml"><link rel="icon" href="/favicon.ico?v=2" sizes="any"><link rel="apple-touch-icon" href="/apple-touch-icon.png?v=2">
<script>document.documentElement.classList.add('js')</script>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex">
<title>@yield('title', 'Atlas') · Mali Media Group</title>
<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600&display=swap" rel="stylesheet">
<link rel="stylesheet" href="{{ asset('css/app.css') }}?v=29">
</head>
<body @if (isset($plan) && $plan instanceof \App\Models\Plan) style="--nm:{{ $plan->monthCount() }}" @endif>
@php($me = auth()->user())
<header class="topbar">
  <a class="logo brand" href="{{ route('home') }}" aria-label="atlas by mali media group">@include('partials.atlas-mark', ['size' => 28, 'color' => '#ffffff', 'class' => 'topbar-globe'])<span class="brand-txt"><span class="brand-word">atlas<span class="dot">.</span></span><span class="brand-by">by mali media group<span class="dot">.</span></span></span></a>
  <nav class="nav">
    @if ($me->isInternal())
    <a href="{{ route('cockpit') }}" class="{{ request()->routeIs('cockpit') ? 'on' : '' }}">Cockpit</a>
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
@auth
<footer class="site-foot">
  <div class="sf-in">
    <div class="sf-brand">
      @include('partials.atlas-mark', ['size' => 40, 'color' => '#ffffff', 'class' => 'sf-globe'])
      <div><span class="sf-name">atlas<span class="dot">.</span></span><span class="sf-line">{{ __('atlas.footer_line') }}</span></div>
    </div>
    <nav class="sf-nav" aria-label="{{ __('atlas.footer_nav') }}">
      @if (auth()->user()->isInternal())
        <a href="{{ route('cockpit') }}">Cockpit</a><a href="{{ route('clients.index') }}">Klanten</a><a href="{{ route('portal.home') }}">Klantweergave</a>
        @if (auth()->user()->isAdmin())<a href="{{ route('users.index') }}">Gebruikers</a><a href="{{ route('exact.index') }}">Exact Online</a>@endif
      @else
        <a href="{{ route('portal.home') }}">{{ __('atlas.my_plans') }}</a>
      @endif
      <a href="{{ route('password') }}">{{ __('atlas.footer_account') }}</a>
    </nav>
    <div class="sf-by">
      <span>{{ __('atlas.footer_by') }} <a href="https://www.malimedia.be" rel="noopener" target="_blank">mali media group<span class="dot">.</span></a></span>
      <span class="sf-small">© {{ now()->year }}</span>
    </div>
  </div>
</footer>
@endauth
</body>
</html>
