@extends('layouts.app')
@section('title', __('atlas.my_plans'))
@section('content')
<div class="head"><div><h1>{{ auth()->user()->isInternal() ? 'Klantweergave' : __('atlas.my_plans') }}</h1>
<p class="sub">{{ auth()->user()->isInternal() ? 'Zo zien klanten hun gedeelde plannen.' : __('atlas.shared_sub') }}</p></div></div>
@php($any = false)
@foreach ($clients as $c)
@if ($c->plans->isNotEmpty())
@php($any = true)
<div class="card"><div class="client-head">@if ($c->logo_path)<span class="logo-preview"><img src="{{ route('clients.logo.show', $c) }}" alt="{{ $c->name }}"></span>@endif<h2>{{ $c->name }}</h2><span class="powered-dark">powered by <strong>atlas.</strong></span></div><table><tr><th>{{ __('atlas.plan') }}</th><th>{{ __('atlas.year') }}</th><th>{{ __('atlas.status') }}</th></tr>
@foreach ($c->plans as $p)<tr><td><a href="{{ route('portal.plan', $p) }}">{{ $p->name }}</a></td><td>{{ $p->period() }}</td><td><span class="badge b-{{ $p->status }}">{{ __('atlas.plan_status')[$p->status] ?? $p->status }}</span></td></tr>@endforeach
</table></div>
@endif
@endforeach
@if (! $any)<div class="card"><p class="muted">{{ __('atlas.none_shared') }}</p></div>@endif
@endsection
