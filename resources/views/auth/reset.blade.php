@include('auth._panel_head', ['title' => $invite ? __('atlas.choose_password_title') : __('atlas.reset_title')])
  <h1>{{ $invite ? __('atlas.choose_password_title') : __('atlas.reset_title') }}</h1><p class="sub">{{ __('atlas.choose_password_sub') }}</p>
  @include('partials.messages')
  <form method="post" action="{{ route('password.update') }}">@csrf
    <input type="hidden" name="token" value="{{ $token }}"><input type="hidden" name="invite" value="{{ $invite ? 1 : 0 }}">
    <div class="field"><label for="email">{{ __('atlas.email_address') }}</label><input type="email" id="email" name="email" value="{{ old('email', $email) }}" required autocomplete="username" readonly></div>
    <div class="field"><label for="password">{{ __('atlas.new_password') }}</label><input type="password" id="password" name="password" required autofocus autocomplete="new-password" minlength="12"></div>
    <div class="field"><label for="password_confirmation">{{ __('atlas.repeat_password') }}</label><input type="password" id="password_confirmation" name="password_confirmation" required autocomplete="new-password" minlength="12"></div>
    <button class="btn gold" style="width:100%;justify-content:center">{{ __('atlas.set_password_button') }}</button>
  </form>
</div></div></body></html>
