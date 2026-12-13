{{-- Atlas-beeldmerk: wereldbol met gouden punt. $size (px), $color (lijnkleur), $spin (bool) --}}
@php($size = $size ?? 48)
@php($color = $color ?? '#013047')
@php($spin = $spin ?? false)
<svg class="atlas-mark{{ $spin ? ' spin' : '' }}" width="{{ $size }}" height="{{ $size }}" viewBox="0 0 48 48" role="img" aria-label="Atlas">
  <circle cx="23" cy="23" r="18" fill="none" stroke="{{ $color }}" stroke-width="3"/>
  <line x1="5" y1="23" x2="41" y2="23" stroke="{{ $color }}" stroke-width="2.4"/>
  <ellipse class="m m1" cx="23" cy="23" rx="7.5" ry="18" fill="none" stroke="{{ $color }}" stroke-width="2.4"/>
  @if ($spin)
  <ellipse class="m m2" cx="23" cy="23" rx="7.5" ry="18" fill="none" stroke="{{ $color }}" stroke-width="2.4"/>
  @endif
  <circle cx="40.5" cy="40.5" r="5" fill="#DBBF79"/>
</svg>
