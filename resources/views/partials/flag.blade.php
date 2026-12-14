{{-- Rond landenbolletje voor een markt. Verwacht $name; optioneel $size (px). Onbekend land: beginletter in de marktkleur ($color). --}}
@php($code = \App\Support\Format::countryCode($name))
<span class="flag {{ $code ? 'flag-'.$code : 'flag-x' }}" style="--fs:{{ $size ?? 18 }}px;{{ ! $code && isset($color) ? '--c:'.$color : '' }}" aria-hidden="true">@unless ($code){{ mb_strtoupper(mb_substr($name, 0, 1)) }}@endunless</span>
