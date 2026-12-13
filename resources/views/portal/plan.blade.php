@extends('layouts.app')
@section('title', $plan->name)
@section('content')
@php($F = \App\Support\Format::class)
@if (auth()->user()->isInternal())<div class="flash">Je bekijkt dit plan zoals een beslisser van de klant het ziet. <a href="{{ route('plans.show', $plan) }}">Terug naar het plan</a></div>@endif
<div class="v-hero">
  <div><p class="client">{{ $plan->client->name }}</p><h1>{{ $plan->name }} · {{ $plan->year }}</h1>
  <span class="badge">{{ __('atlas.plan_status')[$plan->status] ?? $plan->status }}</span></div>
  <div class="actions"><a class="btn ghost" href="{{ route('portal.print', $plan) }}" target="_blank">{{ __('atlas.print_pdf') }}</a></div>
</div>
@include('plans._visual', ['rows' => $rows, 'amounts' => $amounts])
@if ($plan->objectives)<div class="card"><h2>{{ __('atlas.objectives') }}</h2><p style="white-space:pre-line;margin:0">{{ $plan->objectives }}</p></div>@endif
@if (count($rows))
<details class="card v-details"><summary>{{ $amounts ? __('atlas.details_table') : __('atlas.details_table_plain') }}</summary>
@include('plans._budget', ['rows' => $rows, 'amounts' => $amounts, 'internal' => false])
</details>
@endif
<div class="grid g2">
@if ($decisions->isNotEmpty())
<div class="card"><h2>{{ __('atlas.decisions') }}</h2>
@foreach ($decisions as $d)<div class="item"><strong>{{ $d->title }}</strong><div class="small muted">{{ $F::date($d->decided_on) }}{{ $d->decided_by ? ' · '.$d->decided_by : '' }}</div>@if ($d->reason)<div>{{ $d->reason }}</div>@endif</div>@endforeach
</div>@endif
@if ($tasks->isNotEmpty())
<div class="card"><h2>{{ __('atlas.tasks') }}</h2>
@foreach ($tasks as $t)<div class="item"><strong>{{ $t->title }}</strong> <span class="badge {{ $t->status === 'klaar' ? 'b-active' : ($t->status === 'bezig' ? 'b-approved' : 'b-draft') }}">{{ __('atlas.task_status')[$t->status] ?? $t->status }}</span>
<div class="small muted">{{ collect([$t->assignee?->name, $t->due_on ? __('atlas.due').' '.$F::date($t->due_on) : null])->filter()->join(' · ') }}</div>@if ($t->description)<div>{{ $t->description }}</div>@endif</div>@endforeach
</div>@endif
</div>
@endsection
