{{-- Rond landenbolletje voor een markt. Verwacht $name; optioneel $size (px). Een markt met meerdere landen ("België en Luxemburg") krijgt overlappende bolletjes. Onbekend land: beginletter in de marktkleur ($color). --}}
@php($parts = collect(preg_split('/\s+(?:en|et|and|&)\s+|\s*[,\/+]\s*/iu', trim($name)))->filter()->values())
@php($codes = $parts->map(fn ($p) => \App\Support\Format::countryCode($p)))
@if ($parts->count() > 1 && $codes->every(fn ($c) => $c))
<span class="flag-multi" aria-hidden="true">@foreach ($codes as $code)<span class="flag flag-{{ $code }}" style="--fs:{{ $size ?? 18 }}px"></span>@endforeach</span>
@else
@php($code = \App\Support\Format::countryCode($name))
<span class="flag {{ $code ? 'flag-'.$code : 'flag-x' }}" style="--fs:{{ $size ?? 18 }}px;{{ ! $code && isset($color) ? '--c:'.$color : '' }}" aria-hidden="true">@unless ($code){{ mb_strtoupper(mb_substr($name, 0, 1)) }}@endunless</span>
@endif
