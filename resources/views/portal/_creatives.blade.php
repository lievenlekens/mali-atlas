{{-- Advertenties per maand uit de rapporten. Verwacht $creatives (collectie AdCreative) en $plan; optioneel $manage (intern: verbergen/tonen). --}}
@php($manage = $manage ?? false)
@php($creatives = $manage ? $creatives->loadMissing('reactions.user') : $creatives)
@php($M = $plan->localNames())
@php($creatives = $creatives->reject(fn ($c) => str_contains(mb_strtolower((string) $c->channel), 'video')))
@php($byMonth = $creatives->groupBy('month')->sortKeys())
@if ($byMonth->isNotEmpty())
@php($last = $byMonth->keys()->last())
<div class="card v-card ads" data-ads>
  <div class="v-head"><h2>{{ __('atlas.ads_title') }}</h2>
    <div class="seg ads-months" role="group" aria-label="{{ __('atlas.ads_title') }}">
      @foreach ($byMonth as $m => $list)<button type="button" data-ads-month="{{ $m }}" aria-pressed="{{ $m === $last ? 'true' : 'false' }}">{{ $M[$m - 1] }}</button>@endforeach
    </div>
  </div>
  @foreach ($byMonth as $m => $list)
  <div class="ads-month" data-ads-panel="{{ $m }}" @if ($m !== $last) hidden @endif>
    @foreach ($list->groupBy(fn ($c) => $c->channel ?: __('atlas.ads_other'))->sortBy(fn ($g, $k) => array_search($k, ['Facebook', 'Facebook video', 'Instagram video', 'TikTok', 'Google Ads'], true) === false ? 99 : array_search($k, ['Facebook', 'Facebook video', 'Instagram video', 'TikTok', 'Google Ads'], true)) as $channel => $group)
    <section class="ads-channel">
      <h3>{{ $channel }}</h3>
      <div class="ads-grid">
      @foreach ($group as $c)
      <figure class="ad {{ $c->visible ? '' : 'off' }}">
        <button type="button" class="ad-open" data-ad-src="{{ route('creatives.show', $c) }}" data-ad-caption="{{ $c->caption }}" data-ad-label="{{ trim(($c->channel ?? '').($c->market ? ' · '.$c->market : '').' · '.$M[$c->month - 1]) }}" data-ad-react="{{ ! $manage && ! auth()->user()->isInternal() ? route('creatives.react', $c) : '' }}" data-ad-comment="{{ ! $manage ? ($c->reactions->first()?->comment ?? '') : '' }}" data-ad-comments="{{ $manage ? $c->reactions->filter(fn ($x) => $x->comment)->map(fn ($x) => $x->user->name.': '.$x->comment)->join("\n") : '' }}" aria-label="{{ __('atlas.ads_open') }}: {{ $c->channel }}">
          <img src="{{ route('creatives.show', $c) }}" alt="{{ $c->caption ?: $c->channel }}" loading="lazy" @if ($c->width) width="{{ $c->width }}" height="{{ $c->height }}" @endif>
        </button>
        <figcaption>@if ($c->market)@include('partials.flag', ['name' => $c->market, 'size' => 14])<span>{{ $c->market }}</span>@endif
          @if ($manage)
            @php($rx = $c->reactions)
            @if ($rx->isNotEmpty())<span class="ad-rx" title="{{ $rx->map(fn ($x) => $x->user->name.': '.($x->reaction === 'goed' ? 'spreekt aan' : ($x->reaction === 'minder' ? 'liever niet' : 'opmerking')).($x->comment ? ' · '.$x->comment : ''))->join(' | ') }}">@if ($n = $rx->where('reaction', 'goed')->count())<b class="g">{{ $n }} spreekt aan</b>@endif @if ($n = $rx->where('reaction', 'minder')->count())<b class="m">{{ $n }} liever niet</b>@endif @if ($rx->whereNotNull('comment')->count())<b>opmerking</b>@endif</span>@endif
            <form method="post" action="{{ route('creatives.toggle', [$plan, $c]) }}">@csrf<button class="ad-hide" title="{{ $c->visible ? 'Verbergen voor de klant' : 'Weer tonen aan de klant' }}">{{ $c->visible ? 'Verbergen' : 'Tonen' }}</button></form>
          @elseif (! auth()->user()->isInternal())
            @php($mine = $c->reactions->first())
            <form method="post" action="{{ route('creatives.react', $c) }}" class="ad-react">@csrf
              <button name="reaction" value="goed" class="{{ $mine?->reaction === 'goed' ? 'on g' : '' }}" aria-pressed="{{ $mine?->reaction === 'goed' ? 'true' : 'false' }}">{{ __('atlas.ads_like') }}</button>
              <button name="reaction" value="minder" class="{{ $mine?->reaction === 'minder' ? 'on m' : '' }}" aria-pressed="{{ $mine?->reaction === 'minder' ? 'true' : 'false' }}">{{ __('atlas.ads_dislike') }}</button>
            </form>
          @endif
        </figcaption>
      </figure>
      @endforeach
      </div>
    </section>
    @endforeach
  </div>
  @endforeach
  <p class="v-note">{{ __('atlas.ads_note') }}</p>
  <dialog class="ad-dialog" data-ad-dialog><form method="dialog"><button class="ad-close" aria-label="{{ __('atlas.close') }}">×</button></form><img alt=""><div class="ad-meta"><strong></strong><p></p>
    <p class="ad-comments" hidden></p>
    <form method="post" class="ad-comment" hidden>@csrf<label for="ad-comment-{{ $plan->id }}">{{ __('atlas.ads_comment') }}</label><textarea id="ad-comment-{{ $plan->id }}" name="comment" rows="2" maxlength="1000" placeholder="{{ __('atlas.ads_comment_ph') }}"></textarea><button class="btn sm">{{ __('atlas.save') }}</button></form>
  </div></dialog>
</div>
<script>
(function () {
  document.querySelectorAll('[data-ads]').forEach(function (c) {
    c.querySelectorAll('[data-ads-month]').forEach(function (b) { b.addEventListener('click', function () {
      c.querySelectorAll('[data-ads-month]').forEach(function (x) { x.setAttribute('aria-pressed', x === b ? 'true' : 'false'); });
      c.querySelectorAll('[data-ads-panel]').forEach(function (p) { p.hidden = p.dataset.adsPanel !== b.dataset.adsMonth; });
    }); });
    var d = c.querySelector('[data-ad-dialog]');
    c.querySelectorAll('.ad-open').forEach(function (b) { b.addEventListener('click', function () {
      d.querySelector('img').src = b.dataset.adSrc; d.querySelector('img').alt = b.dataset.adCaption || '';
      d.querySelector('strong').textContent = b.dataset.adLabel || ''; d.querySelector('.ad-meta p').textContent = b.dataset.adCaption || '';
      var f = d.querySelector('.ad-comment'); f.hidden = !b.dataset.adReact; if (b.dataset.adReact) { f.action = b.dataset.adReact; f.querySelector('textarea').value = b.dataset.adComment || ''; }
      var cm = d.querySelector('.ad-comments'); cm.hidden = !b.dataset.adComments; cm.textContent = b.dataset.adComments || '';
      if (d.showModal) d.showModal();
    }); });
    if (d) d.addEventListener('click', function (e) { if (e.target === d) d.close(); });
  });
})();
</script>
@endif
