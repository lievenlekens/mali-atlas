@include('auth._panel_head', ['title' => __('atlas.forgot_title')])
  <h1>{{ __('atlas.forgot_title') }}</h1><p class="sub">{{ __('atlas.forgot_sub') }}</p>
  @include('partials.messages')
  <form method="post" action="{{ route('password.email') }}">@csrf
    <div class="field"><label for="email">{{ __('atlas.email_address') }}</label><input type="email" id="email" name="email" value="{{ old('email') }}" required autofocus autocomplete="username"></div>
    <button class="btn gold" style="width:100%;justify-content:center">{{ __('atlas.forgot_button') }}</button>
  </form>
  <p class="small" style="margin:16px 0 0;text-align:center"><a href="{{ route('login') }}">{{ __('atlas.back_to_login') }}</a></p>
</div></div></body></html>
