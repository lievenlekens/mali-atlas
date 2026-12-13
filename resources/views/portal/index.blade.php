@extends('layouts.app')
@section('title', 'Mijn plannen')
@section('content')
<div class="head"><div><h1>{{ auth()->user()->isInternal() ? 'Klantweergave' : 'Mijn plannen' }}</h1>
<p class="sub">{{ auth()->user()->isInternal() ? 'Zo zien klanten hun gedeelde plannen.' : 'De plannen die Mali Media Group met je deelt.' }}</p></div></div>
@php($any = false)
@foreach ($clients as $c)
@if ($c->plans->isNotEmpty())
@php($any = true)
<div class="card"><h2>{{ $c->name }}</h2><table><tr><th>Plan</th><th>Jaar</th><th>Status</th></tr>
@foreach ($c->plans as $p)<tr><td><a href="{{ route('portal.plan', $p) }}">{{ $p->name }}</a></td><td>{{ $p->year }}</td><td><span class="badge b-{{ $p->status }}">{{ \App\Models\Plan::STATUSES[$p->status] }}</span></td></tr>@endforeach
</table></div>
@endif
@endforeach
@if (! $any)<div class="card"><p class="muted">Er zijn nog geen plannen met je gedeeld.</p></div>@endif
@endsection
