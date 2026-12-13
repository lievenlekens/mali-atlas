@extends('layouts.app')
@section('title', 'Wachtwoord')
@section('content')
<div class="head"><div><h1>Wachtwoord wijzigen</h1><p class="sub">Minstens 12 tekens.</p></div></div>
<div class="card" style="max-width:520px">
<form method="post" action="{{ route('password') }}">@csrf @method('put')
  <div class="field"><label>Huidig wachtwoord</label><input type="password" name="current_password" required autocomplete="current-password"></div>
  <div class="field"><label>Nieuw wachtwoord</label><input type="password" name="password" required autocomplete="new-password"></div>
  <div class="field"><label>Herhaal nieuw wachtwoord</label><input type="password" name="password_confirmation" required autocomplete="new-password"></div>
  <button class="btn">Bewaren</button>
</form>
</div>
@endsection
