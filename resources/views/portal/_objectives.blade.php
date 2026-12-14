{{-- Doelstellingen: eerste regel is de kern, elke volgende regel een punt ("Aanbod: ..." toont het label apart). --}}
@php($lines = collect(preg_split('/\R/', trim((string) $plan->objectives)))->map(fn ($l) => trim($l, " \t-•"))->filter()->values())
@if ($lines->isNotEmpty())
<div class="card obj-card">
  <h2>{{ __('atlas.objectives') }}</h2>
  <div class="obj {{ $lines->count() > 1 ? '' : 'obj-single' }}">
    <p class="obj-lead">{{ $lines->first() }}</p>
    @if ($lines->count() > 1)
    <dl class="obj-list">
      @foreach ($lines->slice(1) as $l)
      @php($parts = preg_match('/^([^:]{2,28}):\s*(.+)$/u', $l, $mm) ? [$mm[1], $mm[2]] : [null, $l])
      <div class="obj-item">@if ($parts[0])<dt>{{ $parts[0] }}</dt>@else<dt aria-hidden="true"></dt>@endif<dd>{{ \Illuminate\Support\Str::ucfirst($parts[1]) }}</dd></div>
      @endforeach
    </dl>
    @endif
  </div>
</div>
@endif
