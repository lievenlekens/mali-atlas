{{--
  Doelstellingen. Eerste regel: de kern. Een tweede regel zonder label: een ondertitel bij de kern.
  Daarna één punt per regel: "Label: tekst". Met ";" in de tekst wordt het punt een uitgelijnde lijst,
  bv. "Kanalen: Google Ads: de kliks; TikTok: het bereik".
--}}
@php($lines = collect(preg_split('/\R/', trim((string) $plan->objectives)))->map(fn ($l) => trim($l, " \t-•"))->filter()->values())
@php($labelOf = fn ($l) => preg_match('/^([^:]{2,28}):\s*(.+)$/u', $l, $mm) ? [$mm[1], $mm[2]] : [null, $l])
@if ($lines->isNotEmpty())
@php($sub = $lines->count() > 1 && $labelOf($lines[1])[0] === null ? $lines[1] : null)
@php($items = $lines->slice($sub ? 2 : 1)->values())
<div class="card obj-card">
  <h2>{{ __('atlas.objectives') }}</h2>
  <div class="obj {{ $items->isNotEmpty() ? '' : 'obj-single' }}">
    <div class="obj-head">
      <p class="obj-lead">{{ $lines->first() }}</p>
      @if ($sub)<p class="obj-sub">{{ $sub }}</p>@endif
    </div>
    @if ($items->isNotEmpty())
    <dl class="obj-list">
      @foreach ($items as $l)
      @php([$label, $text] = $labelOf($l))
      @php($rows = str_contains($text, ';') ? collect(explode(';', $text))->map(fn ($r) => trim($r))->filter()->map(fn ($r) => preg_match('/^([^:]{2,60}):\s*(.+)$/u', $r, $m2) ? [$m2[1], $m2[2]] : [$r, null])->values() : null)
      <div class="obj-item">@if ($label)<dt>{{ $label }}</dt>@else<dt aria-hidden="true"></dt>@endif
        <dd>@if ($rows)<span class="obj-rows">@foreach ($rows as [$a, $b])<span class="obj-r"><strong>{{ $a }}</strong><span>{{ $b !== null ? \Illuminate\Support\Str::ucfirst($b) : '' }}</span></span>@endforeach</span>@else{{ \Illuminate\Support\Str::ucfirst($text) }}@endif</dd></div>
      @endforeach
    </dl>
    @endif
  </div>
</div>
@endif
