@extends('layouts.app')
@section('title', 'Exact Online')
@section('content')
<div class="head"><div><h1>Exact Online</h1><p class="sub">Atlas leest inkoopfacturen en openstaande schulden, om commissiefacturen te koppelen en na te kijken of ze betaald zijn. Atlas schrijft niets in Exact.</p></div></div>
@include('partials.messages')
@error('exact')<div class="errors">{{ $message }}</div>@enderror
<div class="card">
@if (! $configured)
  <h2>Nog niet ingesteld</h2>
  <p>Er is eerst een app nodig in het Exact App Center. Dat gebeurt één keer:</p>
  <ol>
    <li>Ga naar apps.exactonline.com, meld je aan met het Exact-account van Mali Media en kies <strong>Manage apps</strong> &gt; <strong>Register a production app</strong>.</li>
    <li>Naam: <strong>Atlas</strong>. Redirect-URL (exact overnemen):<div class="keybox">{{ $redirect }}</div></li>
    <li>Na het bewaren toont Exact een <strong>Client ID</strong> en een <strong>Client secret</strong>. Zet die in het .env-bestand van atlas.malimedia.be als <code>EXACT_CLIENT_ID</code> en <code>EXACT_CLIENT_SECRET</code>.</li>
    <li>Kom terug naar deze pagina en klik op <strong>Exact Online koppelen</strong>.</li>
  </ol>
@elseif (! $connection || ! $connection->division)
  <h2>Klaar om te koppelen</h2>
  <p>Je wordt naar Exact Online gestuurd om aan te melden en toegang te geven. Daarna kom je hier terug.</p>
  <a class="btn gold" href="{{ route('exact.connect') }}">Exact Online koppelen</a>
@else
  <h2>Gekoppeld</h2>
  <p>Administratie <strong>{{ $connection->division_name ?: $connection->division }}</strong> (nummer {{ $connection->division }}), gekoppeld op {{ $connection->created_at->format('d-m-Y') }}.</p>
  <div class="actions">
    <a class="btn ghost" href="{{ route('exact.connect') }}">Opnieuw koppelen</a>
    <form method="post" action="{{ route('exact.disconnect') }}">@csrf<button class="btn danger">Ontkoppelen</button></form>
  </div>
@endif
</div>
@endsection
