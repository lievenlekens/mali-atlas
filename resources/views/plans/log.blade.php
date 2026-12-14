@extends('layouts.app')
@section('title', 'Logboek')
@section('content')
<div class="head"><div><p class="small muted" style="margin:0"><a href="{{ route('plans.show', $plan) }}">{{ $plan->name }} · {{ $plan->period() }}</a></p><h1>Logboek</h1><p class="sub">Wie zag of wijzigde wat, en wanneer.</p></div></div>
<div class="card"><table><tr><th>Wanneer</th><th>Wie</th><th>Wat</th><th>Details</th></tr>
@forelse ($entries as $e)<tr><td>{{ $e->created_at->format('d-m-Y H:i') }}</td><td>{{ $e->user?->name ?? '—' }}</td><td>{{ $e->action }}</td><td class="small">{{ $e->details }}</td></tr>
@empty<tr><td colspan="4" class="muted">Nog niets.</td></tr>@endforelse</table></div>
@endsection
