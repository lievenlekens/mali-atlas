@extends('layouts.app')
@section('title', 'Exact Online')
@section('content')
<div class="head"><div><h1>Exact Online</h1><p class="sub">Atlas leest inkoopfacturen en betalingen, om commissiefacturen te koppelen en de betaaldatum op te halen. Atlas schrijft niets in Exact.</p></div></div>
@include('partials.messages')
@error('exact')<div class="errors">{{ $message }}</div>@enderror

@if ($connection && $connection->division && $configured)
<div class="card">
  <h2>Gekoppeld</h2>
  <p>Administratie <strong>{{ $connection->division_name ?: $connection->division }}</strong> (nummer {{ $connection->division }}), gekoppeld op {{ $connection->created_at->format('d-m-Y') }}.</p>
  <div class="actions">
    <a class="btn ghost" href="{{ route('exact.connect') }}">Opnieuw koppelen</a>
    <form method="post" action="{{ route('exact.disconnect') }}">@csrf<button class="btn danger">Ontkoppelen</button></form>
  </div>
</div>
@endif

<div class="card">
  <h2>{{ $configured ? 'App-registratie in Exact' : 'Stap 1: app registreren in Exact Online' }}</h2>
  @unless ($configured)
  <ol>
    <li>Meld je aan in Exact Online, administratie <strong>8030 Mali Media Group</strong>.</li>
    <li>Ga naar <strong>Import/Export &gt; App-registraties</strong> en maak een nieuwe registratie.</li>
    <li>Naam: <strong>Atlas</strong>. Redirect-URL, letterlijk overnemen:<div class="keybox">{{ $redirect }}</div></li>
    <li>Bewaar. Exact toont dan een <strong>Client ID</strong> en een <strong>Client secret</strong>. Plak die hieronder.</li>
  </ol>
  @endunless
  <form method="post" action="{{ route('exact.credentials') }}" class="grid g3">@csrf
    <div class="field"><label>Client ID</label><input type="text" name="client_id" value="{{ $clientId }}" required autocomplete="off"></div>
    <div class="field"><label>Client secret{{ $configured ? ' (leeg laten = niet wijzigen)' : '' }}</label><input type="password" name="client_secret" autocomplete="new-password" @unless ($configured) required @endunless></div>
    <div class="field"><label>&nbsp;</label><button class="btn">Bewaren</button></div>
  </form>
  <p class="small muted">Atlas bewaart deze gegevens versleuteld en toont het secret nooit opnieuw.</p>
</div>

@if ($configured && ! ($connection && $connection->division))
<div class="card">
  <h2>Stap 2: koppelen</h2>
  <p>Je wordt naar Exact Online gestuurd om aan te melden en toegang te geven. Daarna kom je hier terug.</p>
  <a class="btn gold" href="{{ route('exact.connect') }}">Exact Online koppelen</a>
</div>
@endif
@endsection
