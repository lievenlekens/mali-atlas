@extends('layouts.app')
@section('title', __('atlas.password_title'))
@section('content')
<div class="head"><div><h1>{{ __('atlas.password_title') }}</h1><p class="sub">{{ __('atlas.password_min') }}</p></div></div>
<div class="card" style="max-width:520px">
<form method="post" action="{{ route('password') }}">@csrf @method('put')
  <div class="field"><label>{{ __('atlas.current_password') }}</label><input type="password" name="current_password" required autocomplete="current-password"></div>
  <div class="field"><label>{{ __('atlas.new_password') }}</label><input type="password" name="password" required autocomplete="new-password"></div>
  <div class="field"><label>{{ __('atlas.repeat_password') }}</label><input type="password" name="password_confirmation" required autocomplete="new-password"></div>
  <button class="btn">{{ __('atlas.save') }}</button>
</form>
</div>
@endsection
