@extends('layouts.app')
@section('title', $plan->name)
@section('content')
@php($F = \App\Support\Format::class)
@php($rows = $calc->rows())
@php($warnings = $calc->warnings())
<div class="head">
  <div><p class="small muted" style="margin:0"><a href="{{ route('clients.show', $plan->client) }}">{{ $plan->client->name }}</a></p>
  <h1>{{ $plan->name }}</h1>
  <p class="sub"><span class="hero-period">{{ $plan->period() }}</span><span class="badge b-{{ $plan->status }}">{{ \App\Models\Plan::STATUSES[$plan->status] }}</span>
  @if ($plan->isShared())<span class="badge b-active">Gedeeld met klant sinds {{ $F::date($plan->shared_at) }}</span>@else<span class="badge b-cancelled">Alleen intern</span>@endif</p></div>
  <div class="actions">
    @if ($plan->isShared())<a class="btn ghost" href="{{ route('portal.plan', $plan) }}">Bekijk als klant</a>@endif
    <a class="btn ghost" href="{{ route('plans.print', $plan) }}" target="_blank">Afdruk (klant)</a>
    @if ($internal)<a class="btn ghost" href="{{ route('plans.print', [$plan, 'intern' => 1]) }}" target="_blank">Afdruk (intern)</a>@endif
    <a class="btn ghost" href="{{ route('plans.log', $plan) }}">Logboek</a>
    @if ($canManage)<form method="post" action="{{ route('plans.duplicate', $plan) }}">@csrf<button class="btn ghost" title="Maakt een kopie met dezelfde markten en kanalen voor {{ $plan->year + 1 }}">Kopie voor {{ $plan->year + 1 }}</button></form>@endif
  </div>
</div>

@if ($warnings)
<div class="errors" style="margin:0 0 16px"><strong>Controle</strong><ul>@foreach ($warnings as $w)<li>{{ $w }}</li>@endforeach</ul></div>
@endif
@php($hasCm = $internal && count($rows) && (float) $plan->commission_pct > 0)
<nav class="tabs" role="tablist" aria-label="{{ $plan->name }}">
  <button type="button" role="tab" data-tab="overzicht" aria-selected="true">Overzicht</button>
  @if ($canManage)<button type="button" role="tab" data-tab="markten" aria-selected="false">Markten en kanalen</button>@endif
  @if ($internal && count($rows))<button type="button" role="tab" data-tab="opvolging" aria-selected="false">Opvolging</button>@endif
  @if ($canManage && count($rows))<button type="button" role="tab" data-tab="resultaten" aria-selected="false">Resultaten</button>@endif
  @php($allCreatives = $plan->creatives()->get()->reject(fn ($c) => str_contains(mb_strtolower((string) $c->channel), 'video')))
  @if ($allCreatives->isNotEmpty())<button type="button" role="tab" data-tab="advertenties" aria-selected="false">Advertenties</button>@endif
  <button type="button" role="tab" data-tab="beslissingen" aria-selected="false">Beslissingen en taken</button>
  @if ($canManage)<button type="button" role="tab" data-tab="instellingen" aria-selected="false">Plan en delen</button>@endif
  @if ($hasCm)<button type="button" role="tab" data-tab="commissie" aria-selected="false">Commissie</button>@endif
</nav>
<section class="tab-panel" data-panel="overzicht" role="tabpanel">
<div class="grid g4">
  <div class="stat accent"><div class="l">Totaalbudget</div><div class="n">{{ $F::eur($plan->total_budget) }}</div><div class="x">{{ $plan->client->vatRate() > 0 ? 'excl. btw · incl. 21%: '.$F::eur($plan->total_budget * (1 + $plan->client->vatRate() / 100)) : ($plan->client->vat_regime === 'eu' ? 'btw verlegd, geen btw' : 'geen btw (buiten EU)') }}</div></div>
  @foreach ($plan->markets->take(2) as $m)
  <div class="stat"><div class="l">{{ $m->name }}</div><div class="n">{{ $F::eur($plan->total_budget * $m->share_pct / 100) }}</div><div class="x">{{ $F::pct($m->share_pct) }}</div></div>
  @endforeach
  @if ($internal)
  @php($in = $calc->internal())
  <div class="stat"><div class="l">Intern: {{ $in['fees'] > 0 ? 'management fee + commissie' : 'commissie' }}</div><div class="n">{{ $F::eur($in['fees'] + $in['commission']) }}</div><div class="x">Nooit zichtbaar voor de klant</div></div>
  @endif
</div>


<div style="margin-top:20px">@include('plans._visual', ['rows' => $rows, 'amounts' => true, 'showKpis' => false, 'results' => $plan->results()->get()])</div>

<details class="card v-details" open><summary>Budget per maand (tabel)</summary>
@include('plans._budget', ['amounts' => true, 'internal' => $internal])
</details>
</section>

@if ($internal && count($rows))
<section class="tab-panel" data-panel="opvolging" role="tabpanel">
@php($tr = $calc->tracking($rows))
<div class="card" id="opvolging"><div class="v-head"><h2>Opvolging</h2><span class="small muted">Gepland {{ $F::eur($tr['planned']) }} · geboekt {{ $F::eur($tr['booked']) }} · gefactureerd {{ $F::eur($tr['invoiced']) }} · gerealiseerd {{ $F::eur($tr['realised']) }}</span></div>
<p class="small muted" style="margin-top:-6px">Per kanaal het jaarbedrag. Gepland komt uit het plan. Geboekt en gefactureerd blijven intern; gerealiseerd (besteed) zien beslissers van de klant als voortgang, als het plan met bedragen gedeeld is.</p>
<div class="track-form" style="font-size:12px;text-transform:uppercase;letter-spacing:.4px;color:var(--muted);padding-bottom:6px;border-bottom:1px solid var(--line)"><span>Kanaal</span><span style="text-align:right">Gepland</span><span>Geboekt (€)</span><span>Gefactureerd (€)</span><span>Gerealiseerd (€)</span><span></span></div>
@foreach ($rows as $r)
@php($p = $r['placement'])
<form method="post" action="{{ route('placements.track', $p) }}" class="track-form" style="padding:8px 0;border-bottom:1px solid #f0f2f4">@csrf @method('put')
  <span>{{ $p->channel }} <span class="small muted">· {{ $r['market']->name }}</span>@if ($p->tracked_on)<br><span class="small muted">bijgewerkt {{ $F::date($p->tracked_on) }}</span>@endif</span>
  <span style="text-align:right;font-variant-numeric:tabular-nums"><strong>{{ $F::eur($r['yearly']) }}</strong></span>
  <input type="number" name="booked_amount" value="{{ $p->booked_amount !== null ? (float) $p->booked_amount : '' }}" step="0.01" min="0" aria-label="Geboekt {{ $p->channel }}">
  <input type="number" name="invoiced_amount" value="{{ $p->invoiced_amount !== null ? (float) $p->invoiced_amount : '' }}" step="0.01" min="0" aria-label="Gefactureerd {{ $p->channel }}">
  <input type="number" name="realised_amount" value="{{ $p->realised_amount !== null ? (float) $p->realised_amount : '' }}" step="0.01" min="0" aria-label="Gerealiseerd {{ $p->channel }}">
  <button class="btn ghost sm">Bewaren</button>
  @if ($r['yearly'] > 0)
  <div class="t-bars" style="grid-column:1/-1">
    @foreach ([['booked_amount', '#007BB0', 'Geboekt'], ['invoiced_amount', '#A8822E', 'Gefactureerd'], ['realised_amount', '#013047', 'Gerealiseerd']] as [$f, $c, $l])
    @if ($p->$f !== null)<div class="t-bar" title="{{ $l }}: {{ $F::pct($p->$f / $r['yearly'] * 100) }} van gepland"><span style="width:{{ min(100, $p->$f / $r['yearly'] * 100) }}%;background:{{ $c }}"></span></div>@endif
    @endforeach
  </div>@endif
</form>
@endforeach
<div class="v-legend" style="margin-top:12px"><span><i style="background:#007BB0"></i>Geboekt</span><span><i style="background:#A8822E"></i>Gefactureerd</span><span><i style="background:#013047"></i>Gerealiseerd</span><span>t.o.v. gepland</span></div>
</div>
</section>
@endif

@if ($canManage && count($rows))
<section class="tab-panel" data-panel="resultaten" role="tabpanel">
@php($results = $plan->results()->get())
@include('portal._results_months', ['results' => $results])
@php($reports = $plan->reports()->get())
@php($withData = $results->pluck('month')->unique()->sort()->values())
@php($rm = (int) request('resultaten', $withData->last() ?? ($plan->currentMonth() ?? 1)))
<div class="card" id="resultaten">
  <div class="v-head"><h2>Resultaten</h2><span class="small muted">Atlas haalt nooit zelf cijfers op. Laad het maandrapport op; Atlas stelt voor, jij bevestigt.</span></div>
  <form method="post" action="{{ route('results.upload', $plan) }}" enctype="multipart/form-data" class="res-upload">@csrf
    <div class="field"><label>Maand</label><select name="month">@foreach ($plan->monthNames() as $i => $mn)<option value="{{ $i + 1 }}" @selected($rm === $i + 1)>{{ $mn }}</option>@endforeach</select></div>
    <div class="field"><label>Titel (optioneel)</label><input type="text" name="title" placeholder="bv. Rapport Meta oktober"></div>
    <div class="field"><label>Bestand: het maandrapport in PowerPoint, een CSV of Excel uit Meta, Google Ads of TikTok, of een PDF</label><input type="file" name="file" accept=".pptx,.csv,.txt,.xlsx,.pdf" required></div>
    <label class="check"><input type="checkbox" name="visible_to_client" value="1"> Rapport ook tonen aan de klant</label>
    <button class="btn gold">Opladen</button>
  </form>
  @if ($reports->isNotEmpty())
  <table style="margin-top:14px"><tr><th>Rapport</th><th>Maand</th><th>Stand</th><th>Klant ziet het</th><th></th></tr>
  @foreach ($reports as $rep)
  <tr><td><a href="{{ route('reports.download', $rep) }}">{{ $rep->title }}</a><div class="small muted">{{ $rep->original_name }}</div></td>
    <td>{{ $plan->monthName($rep->month) }}</td>
    <td>@if ($rep->processed_at)<span class="badge b-active">Verwerkt</span>@elseif ($rep->readable())<a class="btn ghost sm" href="{{ route('results.process', [$plan, $rep]) }}">Verwerken</a>@else<span class="small muted">PDF: cijfers met de hand</span>@endif</td>
    <td><form method="post" action="{{ route('results.toggle', [$plan, $rep]) }}">@csrf<button class="btn ghost sm">{{ $rep->visible_to_client ? 'Ja, verbergen' : 'Nee, tonen' }}</button></form></td>
    <td><form method="post" action="{{ route('results.destroy', [$plan, $rep]) }}">@csrf @method('delete')<button class="btn ghost sm">Verwijderen</button></form></td></tr>
  @endforeach</table>
  @endif

  @php($hl = $plan->highlights()->where('month', $rm)->first())
  @php($hlSuggest = $hl ? [] : \App\Services\Highlights::suggest($plan, $rm))
  <div class="hl-edit">
    <div class="v-head" style="margin-top:20px"><h3 style="margin:0">Hoogtepunten van {{ $plan->monthLong($rm) }}</h3>
      <span class="small muted">@if ($hl){{ $hl->visible ? 'Zichtbaar voor de klant' : 'Nog niet zichtbaar voor de klant' }}@elseif ($hlSuggest)Voorstel van Atlas uit de cijfers: lees na en pas aan @else Nog geen cijfers voor deze maand @endif</span></div>
    @if ($hl || $hlSuggest)
    <form method="post" action="{{ route('highlights.save', [$plan, $rm]) }}">@csrf @method('put')
      <textarea name="body" rows="{{ max(3, count($hlSuggest) + 1) }}" aria-label="Hoogtepunten, één per regel">{{ $hl ? $hl->body : implode("\n", $hlSuggest) }}</textarea>
      <div class="actions" style="margin-top:8px;justify-content:space-between"><label class="check"><input type="checkbox" name="visible" value="1" @checked($hl?->visible)> Tonen aan de klant</label><button class="btn sm">Bewaren</button></div>
    </form>
    <p class="hint">Eén hoogtepunt per regel. De klant ziet de hoogtepunten van de laatste maand die je zichtbaar zet, bovenaan de resultaten.</p>
    @endif
  </div>
  <div class="v-head" style="margin-top:20px"><h3 style="margin:0">Cijfers per maand</h3>
    <div class="res-months">@foreach ($plan->monthNames() as $i => $mn)<a href="{{ route('plans.show', $plan) }}?resultaten={{ $i + 1 }}#resultaten" class="{{ $rm === $i + 1 ? 'on' : '' }} {{ $withData->contains($i + 1) ? 'has' : '' }}">{{ $mn }}</a>@endforeach</div></div>
  <form method="post" action="{{ route('results.manual', [$plan, $rm]) }}">@csrf @method('put')
  <table>
    <tr><th>Kanaal</th><th class="num">Verwacht: views</th><th class="num">Impressies</th><th class="num">Verwacht: kliks</th><th class="num">Klikken</th><th class="num">Bereik</th><th class="num">Kosten (intern)</th></tr>
    @foreach ($rows as $r)
    @php($p = $r['placement'])
    @php($ex = \App\Services\BudgetCalculator::expectedByMonth($r)[$rm])
    @php($res = $results->where('placement_id', $p->id)->firstWhere('month', $rm))
    <tr><td>{{ $p->channel }} <span class="small muted">· {{ $r['market']->name }}</span></td>
      <td class="num muted">{{ $ex['views'] !== null ? $F::num($ex['views']) : '—' }}</td>
      <td class="num"><input type="number" name="r[{{ $p->id }}][impressions]" value="{{ $res?->impressions }}" min="0" style="width:120px" aria-label="Impressies {{ $p->channel }}"></td>
      <td class="num muted">{{ $ex['clicks'] !== null ? $F::num($ex['clicks']) : '—' }}</td>
      <td class="num"><input type="number" name="r[{{ $p->id }}][clicks]" value="{{ $res?->clicks }}" min="0" style="width:100px" aria-label="Klikken {{ $p->channel }}"></td>
      <td class="num"><input type="number" name="r[{{ $p->id }}][reach]" value="{{ $res?->reach }}" min="0" style="width:110px" aria-label="Bereik {{ $p->channel }}"></td>
      <td class="num"><input type="number" name="r[{{ $p->id }}][spend]" value="{{ $res?->spend !== null ? (float) $res->spend : '' }}" min="0" step="0.01" style="width:110px" aria-label="Kosten {{ $p->channel }}"></td></tr>
    @endforeach
  </table>
  <div class="actions" style="margin-top:10px;justify-content:flex-end"><button class="btn">Cijfers van {{ $plan->monthName($rm) }} bewaren</button></div>
  </form>
</div>
</section>
@endif

@if ($internal && count($rows) && (float) $plan->commission_pct > 0)
<section class="tab-panel" data-panel="commissie" role="tabpanel">
@php($cm = $calc->commissionByMonth($rows))
@php($sets = $plan->settlements()->get()->keyBy('month'))
@php($paidSum = $sets->filter(fn ($x) => $x->paid_on)->sum(fn ($x) => $cm[$x->month - 1]))
<div class="card" id="commissie">
  <div class="v-head"><h2>Commissie {{ $plan->commission_partner }}</h2>
    <div class="actions">
      @if (\App\Services\ExactOnline::connected())
        <a class="btn ghost sm" href="{{ route('commission.exact', $plan) }}">Factuur zoeken in Exact</a>
        @if ($sets->whereNotNull('exact_entry_id')->isNotEmpty())<form method="post" action="{{ route('commission.refresh', $plan) }}">@csrf<button class="btn ghost sm">Stand nakijken in Exact</button></form>@endif
      @elseif (auth()->user()->isAdmin())
        <a class="btn ghost sm" href="{{ route('exact.index') }}">Exact Online koppelen</a>
      @endif
    </div>
  </div>
  <p class="small muted" style="margin-top:-6px">{{ $F::pct($plan->commission_pct) }} op de mediakost ({{ $F::eur($calc->internal()['media']) }})@if (collect($rows)->sum(fn ($r) => (float) $r['placement']->management_fee) > 0), nooit op de management fee @endif.@if ($plan->commissionAtEnd()) Campagne: één factuur op het einde ({{ $plan->monthWithYear($plan->monthCount()) }}).@endif Bedragen zonder btw; bij "Bedrag factuur" vul je het bedrag excl. btw in. Totaal {{ $F::eur(array_sum($cm)) }}, waarvan {{ $F::eur($paidSum) }} betaald.
    {{ $plan->share_commission ? 'De klant ziet dit bedrag en de stand per maand.' : 'Niet zichtbaar voor de klant (aan te zetten bij de instellingen van het plan).' }}</p>
  <div class="cm-form cm-head"><span>Maand</span><span style="text-align:right">Commissie</span><span>Factuurnr. {{ $plan->commission_partner ?: 'partner' }}</span><span>Factuurdatum</span><span>Bedrag factuur</span><span>Betaald op</span><span></span></div>
  @foreach ($plan->monthNames() as $i => $mn)
  @php($st = $sets->get($i + 1))
  <form method="post" action="{{ route('commission.update', [$plan, $i + 1]) }}" class="cm-form {{ $st?->paid_on ? 'paid' : '' }}">@csrf @method('put')
    <span><strong>{{ $mn }}</strong>
      @if ($st?->paid_on)<span class="badge b-active">Betaald</span>@elseif ($st?->partner_invoice_number)<span class="badge b-draft">Factuur ontvangen</span>@endif
      @if ($st?->exact_line_description)<br><span class="small muted">{{ \Illuminate\Support\Str::limit($st->exact_line_description, 60) }}</span>@endif
      @if ($st?->exact_entry_id)<br><span class="small muted">Exact: {{ $st->exact_open ? 'nog open' : 'betaald' }}@if ($st->exact_checked_at) ({{ $st->exact_checked_at->format('d-m') }})@endif</span>@endif
    </span>
    <span style="text-align:right;font-variant-numeric:tabular-nums">{{ $F::eur($cm[$i]) }}</span>
    <input type="text" name="partner_invoice_number" value="{{ $st?->partner_invoice_number }}" aria-label="Factuurnummer {{ $mn }}">
    <input type="date" name="partner_invoice_date" value="{{ $st?->partner_invoice_date?->format('Y-m-d') }}" aria-label="Factuurdatum {{ $mn }}">
    <input type="number" name="partner_invoice_amount" value="{{ $st?->partner_invoice_amount !== null ? (float) $st->partner_invoice_amount : '' }}" step="0.01" min="0" aria-label="Bedrag factuur {{ $mn }}" @if ($st?->partner_invoice_amount !== null && abs((float) $st->partner_invoice_amount - $cm[$i]) > 0.5) class="mismatch" title="Wijkt af van de berekende commissie" @endif>
    <input type="date" name="paid_on" value="{{ $st?->paid_on?->format('Y-m-d') }}" aria-label="Betaald op {{ $mn }}">
    <button class="btn ghost sm">Bewaren</button>
    @if ($st?->partner_invoice_amount !== null)
    @php($diff = round((float) $st->partner_invoice_amount - $cm[$i], 2))
    @if (abs($diff) >= 0.5)<span class="cm-diff {{ $diff > 0 ? 'over' : 'under' }}">{{ $diff > 0 ? 'Teveel gefactureerd: '.$F::eur($diff) : 'Te weinig gefactureerd: '.$F::eur(-$diff) }}</span>@endif
    @endif
  </form>
  @endforeach
  @php($invoicedSum = $sets->sum(fn ($x) => (float) $x->partner_invoice_amount))
  @php($toInvoice = round(array_sum($cm) - $invoicedSum, 2))
  @php($feeYear = collect($rows)->sum(fn ($r) => (float) $r['placement']->management_fee * count($r['active'])))
  @php($budgetYear = collect($rows)->sum('yearly'))
  @php($feeCh = collect($rows)->filter(fn ($r) => (float) $r['placement']->management_fee > 0))
  @php($feeText = \App\Support\Format::feeExplain($rows))
  <p class="cm-how"><strong>Zo rekenen we:</strong> {{ $F::commissionHow($plan, $rows, array_sum($cm)) }}
    <span class="muted">De klant ziet dezelfde berekening.</span></p>
  <div class="cm-total">
    <div><span class="l">Berekende commissie</span><span class="n">{{ $F::eur(array_sum($cm)) }}</span></div>
    <div><span class="l">Gefactureerd door {{ $plan->commission_partner ?: 'partner' }}</span><span class="n">{{ $F::eur($invoicedSum) }}</span></div>
    <div><span class="l">Betaald</span><span class="n">{{ $F::eur($sets->filter(fn ($x) => $x->paid_on)->sum(fn ($x) => (float) ($x->partner_invoice_amount ?? $cm[$x->month - 1]))) }}</span></div>
    @php($invoicedMonths = $sets->filter(fn ($x) => $x->partner_invoice_amount !== null))
    @php($drift = round($invoicedMonths->sum(fn ($x) => (float) $x->partner_invoice_amount - $cm[$x->month - 1]), 2))
    @php($openMonths = collect($plan->monthRange())->reject(fn ($mo) => $invoicedMonths->pluck('month')->contains($mo)))
    <div class="{{ $toInvoice < 0 ? 'over' : '' }}"><span class="l">{{ $toInvoice < 0 ? 'Teveel gefactureerd' : 'Nog te factureren' }}</span><span class="n">{{ $F::eur(abs($toInvoice)) }}</span>
      @if (abs($drift) >= 0.5 && $openMonths->isNotEmpty())
      @php($last = $openMonths->last())
      <span class="x">Verschil tot nu: {{ $drift > 0 ? 'teveel' : 'te weinig' }} {{ $F::eur(abs($drift)) }}. @php($lastAmount = round($cm[$last - 1] - $drift, 2))
      Rechtgezet op de laatste factuur ({{ $plan->monthName($last) }}): {{ $lastAmount >= 0 ? 'die wordt '.$F::eur($lastAmount) : 'dat is meer dan die maand, dus een creditnota van '.$F::eur(-$lastAmount) }}.</span>
      @endif
    </div>
  </div>
</div>
</section>
@endif

@if ($canManage)
<section class="tab-panel" data-panel="markten" role="tabpanel">
<div class="card"><h2>Markten en kanalen</h2>
<p class="small muted">Totaalbudget → markt (%) → kanaal (%) → maand (seizoensverdeling). De management fee per maand gaat van het kanaalbudget af; de rest is mediakost, waarop CPM en CPC de verwachte views en kliks geven.</p>
<form method="post" action="{{ route('markets.bulk', $plan) }}" id="bulk-mk">@csrf @method('put')</form>
@foreach ($plan->markets as $m)
<div class="sub-card mk-edit" data-mk>
  <div class="filters">
    <input type="text" name="markets[{{ $m->id }}][name]" value="{{ $m->name }}" required aria-label="Markt" form="bulk-mk">
    <input type="number" name="markets[{{ $m->id }}][share_pct]" value="{{ (float) $m->share_pct }}" step="0.01" min="0" max="100" style="width:110px" aria-label="Aandeel markt in procent" form="bulk-mk" data-mk-share> <span class="muted">% van het totaal</span>
    <span class="mk-sum" data-mk-sum></span>
  </div>
  <table>
  <tr><th colspan="8" style="padding-left:0"><div class="row-head"><span class="w-txt">Kanaal</span><span class="w-txt">Mediapartner</span><span>Aandeel %</span><span>CPM (€)</span><span>CPC (€)</span><span>Management fee<br>per maand (€)</span><span class="w-months">Loopt in</span><span class="w-auto">Partners</span></div></th></tr>
  @foreach ($m->placements as $p)
  @php($n = 'placements['.$p->id.']')
  <tr><td colspan="8" style="padding:6px 0">
    <div class="row-form">
      <span class="combo"><input type="text" name="{{ $n }}[channel]" value="{{ $p->channel }}" required aria-label="Kanaal" data-combo="kanalen" autocomplete="off" form="bulk-mk"></span>
      <span class="combo"><input type="text" name="{{ $n }}[media_partner]" value="{{ $p->media_partner }}" aria-label="Mediapartner" data-combo="mediapartners" autocomplete="off" form="bulk-mk"></span>
      <input type="number" name="{{ $n }}[share_pct]" value="{{ (float) $p->share_pct }}" step="0.01" min="0" max="100" aria-label="Aandeel in procent" form="bulk-mk" data-pl-share>
      <input type="number" name="{{ $n }}[cpm]" value="{{ $p->cpm !== null ? (float) $p->cpm : '' }}" step="0.01" min="0" aria-label="CPM" form="bulk-mk">
      <input type="number" name="{{ $n }}[cpc]" value="{{ $p->cpc !== null ? (float) $p->cpc : '' }}" step="0.01" min="0" aria-label="CPC" form="bulk-mk">
      <input type="number" name="{{ $n }}[management_fee]" value="{{ (float) $p->management_fee }}" step="0.01" min="0" aria-label="Management fee per maand" form="bulk-mk">
      @include('plans._months', ['selected' => $p->runsAllYear() ? [] : $p->months(), 'label' => $p->monthsLabel(), 'name' => $n.'[active_months]', 'form' => 'bulk-mk'])
      @php($own = is_array($p->season) && count($p->season) === $plan->monthCount())
      <details class="months-pick season-pick"><summary>{{ $own ? 'Eigen seizoen' : 'Seizoen plan' }}</summary>
        <div class="season-grid">@foreach ($plan->monthNames() as $i => $mn)<label>{{ $mn }}<input type="number" step="0.01" min="0" name="{{ $n }}[season][]" value="{{ $own ? (float) $p->season[$i] : '' }}" placeholder="{{ (float) ($calc->season()[$i] ?? 0) }}" form="bulk-mk"></label>@endforeach</div>
        <p class="hint" style="margin:6px 0 0">Leeg = de seizoensverdeling van het plan. Vul je iets in, dan verdeelt Atlas het jaarbudget van dit kanaal volgens deze gewichten (ze hoeven niet op 100 uit te komen).</p>
      </details>
      <label class="check"><input type="checkbox" name="{{ $n }}[visible_to_partners]" value="1" @checked($p->visible_to_partners) form="bulk-mk"> zichtbaar</label>
      <span class="actions"><button class="btn danger sm" form="del-placement-{{ $p->id }}" title="Kanaal {{ $p->channel }} verwijderen">Verwijderen</button></span>
    </div>
    <form method="post" action="{{ route('placements.destroy', $p) }}" id="del-placement-{{ $p->id }}" style="display:none">@csrf @method('delete')</form>
  </td></tr>
  @endforeach
  <tr><td colspan="8" style="padding:6px 0">
    <form method="post" action="{{ route('placements.store', $m) }}" class="row-form add-row">@csrf
      <span class="combo"><input type="text" name="channel" placeholder="Kies of typ kanaal" required aria-label="Nieuw kanaal" data-combo="kanalen" autocomplete="off"></span>
      <span class="combo"><input type="text" name="media_partner" placeholder="Mediapartner" aria-label="Mediapartner" data-combo="mediapartners" autocomplete="off"></span>
      <input type="number" name="share_pct" placeholder="%" step="0.01" min="0" max="100" required aria-label="Aandeel in procent">
      <input type="number" name="cpm" placeholder="CPM" step="0.01" min="0" aria-label="CPM">
      <input type="number" name="cpc" placeholder="CPC" step="0.01" min="0" aria-label="CPC">
      <input type="number" name="management_fee" placeholder="€ per maand" step="0.01" min="0" aria-label="Management fee per maand">
      @include('plans._months', ['selected' => [], 'label' => 'Hele jaar'])
      <label class="check"><input type="checkbox" name="visible_to_partners" value="1"> zichtbaar</label>
      <span class="actions"><button class="btn ghost sm">Kanaal toevoegen</button></span>
    </form>
  </td></tr>
  </table>
  <form method="post" action="{{ route('markets.destroy', $m) }}" style="margin-top:8px">@csrf @method('delete')<button class="btn danger sm">Markt {{ $m->name }} verwijderen</button></form>
</div>
@endforeach
@if ($plan->markets->isNotEmpty())
<div class="save-bar"><span class="muted small" data-mk-total></span><button class="btn" form="bulk-mk">Alles bewaren</button></div>
@endif
<script>
(function () {
  var cards = document.querySelectorAll('[data-mk]');
  function fmt(n) { return (Math.round(n * 100) / 100).toLocaleString('nl-BE') + '%'; }
  function upd() {
    var total = 0;
    cards.forEach(function (c) {
      var ms = parseFloat((c.querySelector('[data-mk-share]') || {}).value) || 0; total += ms;
      var sum = 0; c.querySelectorAll('[data-pl-share]').forEach(function (i) { sum += parseFloat(i.value) || 0; });
      var el = c.querySelector('[data-mk-sum]'); var ok = Math.abs(sum - 100) < 0.01;
      el.textContent = 'Kanalen samen: ' + fmt(sum) + (ok ? '' : ' (moet 100% zijn)'); el.className = 'mk-sum ' + (ok ? 'ok' : 'bad');
    });
    var t = document.querySelector('[data-mk-total]');
    if (t) { var ok = Math.abs(total - 100) < 0.01; t.textContent = 'Markten samen: ' + fmt(total) + (ok ? '' : ' (moet 100% zijn)'); t.className = 'small ' + (ok ? 'muted' : 'bad'); }
  }
  document.addEventListener('input', function (e) { if (e.target.matches('[data-mk-share],[data-pl-share]')) upd(); });
  upd();
})();
</script>
<script type="application/json" id="combo-kanalen">@json(\App\Models\Placement::channelOptions())</script>
<script type="application/json" id="combo-mediapartners">@json(\App\Models\Placement::partnerOptions())</script>
<script src="{{ asset('js/combo.js') }}?v=1" defer></script>
<form method="post" action="{{ route('markets.store', $plan) }}" class="filters" style="margin-top:16px">@csrf
  <input type="text" name="name" placeholder="Nieuwe markt, bv. België" required aria-label="Nieuwe markt">
  <input type="number" name="share_pct" placeholder="% van totaal" step="0.01" min="0" max="100" required style="width:140px" aria-label="Aandeel in procent">
  <button class="btn">Markt toevoegen</button>
</form>
<p class="hint">Kanaal en mediapartner: kies uit de lijst of typ zelf iets nieuws; wat je typt, verschijnt de volgende keer ook in de lijst. "Zichtbaar" betekent: partners en agencies van de klant zien dit kanaal (zonder bedragen).</p>
</div>

</section>
<section class="tab-panel" data-panel="instellingen" role="tabpanel">
<div class="card"><h2>Plan, seizoen en interne afspraken</h2>
<form method="post" action="{{ route('plans.update', $plan) }}">@csrf @method('put')
  <div class="grid g4">
    <div class="field"><label>Naam</label><input type="text" name="name" value="{{ $plan->name }}" required></div>
    <div class="field"><label>Start: maand en jaar</label><span style="display:flex;gap:6px"><select name="start_month" aria-label="Startmaand">@foreach (\App\Models\Plan::MONTHS as $mi => $mn)<option value="{{ $mi + 1 }}" @selected($plan->startMonth() === $mi + 1)>{{ $mn }}</option>@endforeach</select><input type="number" name="year" value="{{ $plan->year }}" min="2020" max="2100" required aria-label="Startjaar" style="width:90px"></span></div>
    <div class="field"><label>Aantal maanden</label><input type="number" name="month_count" value="{{ $plan->monthCount() }}" min="1" max="24" required><span class="hint">{{ $plan->period() }}. Een andere periode zet het seizoen terug op de standaard.</span></div>
    <div class="field"><label>Totaalbudget (€)</label><input type="number" name="total_budget" value="{{ (float) $plan->total_budget }}" step="0.01" min="0" required></div>
    <div class="field"><label>Status</label><select name="status">@foreach (\App\Models\Plan::STATUSES as $k => $v)<option value="{{ $k }}" @selected($plan->status === $k)>{{ $v }}</option>@endforeach</select></div>
  </div>
  <div class="field"><label>Doelstellingen (zichtbaar voor de klant als het plan gedeeld is)</label><textarea name="objectives" style="font-family:inherit;min-height:120px" placeholder="Eerste regel: de kern van de campagne.&#10;Aanbod: ...&#10;Markten: ...">{{ $plan->objectives }}</textarea><span class="hint">Eerste regel is de kern. Daarna één punt per regel; met "Label: tekst" komt het label apart te staan.</span></div>
  <label>Seizoensverdeling (% per maand, samen 100)</label>
  <div class="season">@foreach ($plan->monthNames() as $i => $mn)<div><span class="small muted">{{ $mn }}</span><input type="number" name="season[]" value="{{ $calc->season()[$i] }}" step="0.01" min="0" max="100" aria-label="Seizoen {{ $mn }}"></div>@endforeach</div>
  <div class="intern-box">
    <h2>Alleen intern</h2>
    <div class="grid g3">
      <div class="field"><label>Commissie naar</label><input type="text" name="commission_partner" value="{{ $plan->commission_partner }}" placeholder="bv. Glenaki"></div>
      <div class="field"><label>Commissie (% van mediakost)</label><input type="number" name="commission_pct" value="{{ (float) $plan->commission_pct }}" step="0.01" min="0" max="100"></div>
      <div class="field"><label>Facturatie</label>@if ($plan->commissionAtEnd())<input type="hidden" name="invoice_mode" value="{{ $plan->invoice_mode }}"><p class="small muted" style="margin:6px 0 0">Campagne: één factuur op het einde ({{ $plan->monthWithYear($plan->monthCount()) }}).</p>@else<select name="invoice_mode"><option value="gelijk" @selected($plan->invoice_mode === 'gelijk')>Gelijk per maand</option><option value="besteding" @selected($plan->invoice_mode === 'besteding')>Volgens besteding</option></select>@endif</div>
    </div>
    <label class="check" style="margin:4px 0 10px"><input type="hidden" name="share_commission" value="0"><input type="checkbox" name="share_commission" value="1" @checked($plan->share_commission)> Commissie tonen aan beslissers van de klant (bedrag per maand en of ze betaald is)</label>
    @php($in = $calc->internal())
    <p class="small muted">Mediakost {{ $F::eur($in['media']) }}@if ($in['fees'] > 0) · management fees {{ $F::eur($in['fees']) }}@endif · commissie {{ $F::eur($in['commission']) }} · facturatie per maand: {{ implode(' / ', array_map(fn ($v) => $F::eur($v), $in['invoice'])) }}
    @if ($plan->client->vatRate() > 0)<br>Facturatie incl. {{ $F::pct($plan->client->vatRate()) }} btw: {{ implode(' / ', array_map(fn ($v) => $F::eur($v * (1 + $plan->client->vatRate() / 100)), $in['invoice'])) }}@else<br>{{ $plan->client->vat_regime === 'eu' ? 'Btw verlegd: facturen zonder btw, met vermelding "btw verlegd" en het btw-nummer van de klant.' : 'Klant buiten de EU: facturen zonder btw.' }}@endif</p>
    <div class="field"><label>Interne notities</label><textarea name="internal_notes" style="font-family:inherit;min-height:60px">{{ $plan->internal_notes }}</textarea></div>
  </div>
  <div class="field"><label>Reden van de wijziging (komt in het logboek)</label><input type="text" name="reason" placeholder="bv. budget verschoven op vraag van de klant"></div>
  <button class="btn">Plan bewaren</button>
</form></div>

<div class="card"><h2>Delen met de klant</h2>
@if ($plan->isShared())
<p>Gedeeld sinds {{ $F::date($plan->shared_at) }}. Beslissers {{ $plan->share_budget ? 'zien de bedragen' : 'zien geen bedragen' }}; medewerkers zien de kalender zonder bedragen; partners zien alleen de kanalen die op "zichtbaar" staan. Interne afspraken zijn nooit zichtbaar.</p>
<form method="post" action="{{ route('plans.unshare', $plan) }}">@csrf<button class="btn danger">Niet langer delen</button></form>
@else
<p class="small muted">Wie toegang heeft tot deze klant, ziet het plan pas na delen.</p>
<form method="post" action="{{ route('plans.share', $plan) }}" class="actions">@csrf
  <label class="check"><input type="checkbox" name="share_budget" value="1" checked> Bedragen tonen aan beslissers van de klant</label>
  <button class="btn gold">Delen met klant</button>
</form>
@endif
</div>
</section>
@endif

@if ($allCreatives->isNotEmpty())<section class="tab-panel" data-panel="advertenties" role="tabpanel">@include('portal._creatives', ['creatives' => $allCreatives, 'manage' => true])</section>@endif
<section class="tab-panel" data-panel="beslissingen" role="tabpanel">
<div class="grid g2">
<div class="card"><h2>Beslissingen</h2>
@forelse ($plan->decisions as $d)
<div class="item"><strong>{{ $d->title }}</strong> <span class="badge {{ $d->visibility === 'klant' ? 'b-active' : 'b-cancelled' }}">{{ $d->visibility === 'klant' ? 'Klant ziet dit' : 'Intern' }}</span>
<div class="small muted">{{ $F::date($d->decided_on) }}{{ $d->decided_by ? ' · '.$d->decided_by : '' }}{{ $d->budget_impact !== null ? ' · '.$F::eur($d->budget_impact) : '' }} · genoteerd door {{ $d->user?->name }}</div>
@if ($d->reason)<div>{{ $d->reason }}</div>@endif</div>
@empty<p class="muted">Nog geen beslissingen.</p>@endforelse
<form method="post" action="{{ route('decisions.store', $plan) }}" style="margin-top:14px">@csrf
  <div class="grid g2"><div class="field"><label>Wat werd beslist</label><input type="text" name="title" required></div>
  <div class="field"><label>Datum</label><input type="date" name="decided_on" value="{{ now()->toDateString() }}" required></div></div>
  <div class="field"><label>Waarom</label><textarea name="reason" style="font-family:inherit;min-height:60px"></textarea></div>
  <div class="grid g3"><div class="field"><label>Door wie</label><input type="text" name="decided_by" placeholder="bv. marketingmanager klant"></div>
  <div class="field"><label>Budgetimpact (€)</label><input type="number" name="budget_impact" step="0.01"></div>
  <div class="field"><label>Zichtbaar</label><select name="visibility"><option value="intern">Alleen intern</option><option value="klant">Ook voor beslissers van de klant</option></select></div></div>
  <button class="btn">Beslissing noteren</button>
</form></div>

<div class="card"><h2>Taken</h2>
@forelse ($plan->tasks as $t)
<div class="item"><form method="post" action="{{ route('tasks.update', $t) }}" class="actions" style="float:right">@csrf @method('put')
<select name="status" onchange="this.form.submit()" aria-label="Status">@foreach (\App\Models\Task::STATUSES as $k => $v)<option value="{{ $k }}" @selected($t->status === $k)>{{ $v }}</option>@endforeach</select></form>
<strong @if ($t->status === 'klaar') style="text-decoration:line-through;color:var(--muted)" @endif>{{ $t->title }}</strong>
<div class="small muted">{{ $t->assignee?->name ?? 'Niemand toegewezen' }}{{ $t->due_on ? ' · tegen '.$F::date($t->due_on) : '' }} · {{ \App\Models\Task::VISIBILITY[$t->visibility] }}</div>
@if ($t->description)<div>{{ $t->description }}</div>@endif</div>
@empty<p class="muted">Nog geen taken.</p>@endforelse
<form method="post" action="{{ route('tasks.store', $plan) }}" style="margin-top:14px">@csrf
  <div class="field"><label>Taak</label><input type="text" name="title" required></div>
  <div class="grid g3"><div class="field"><label>Voor wie</label><select name="assignee_id"><option value="">Niemand</option>@foreach ($people as $p)<option value="{{ $p->id }}">{{ $p->name }}</option>@endforeach</select></div>
  <div class="field"><label>Tegen</label><input type="date" name="due_on"></div>
  <div class="field"><label>Zichtbaar</label><select name="visibility">@foreach (\App\Models\Task::VISIBILITY as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select></div></div>
  <div class="field"><label>Uitleg</label><textarea name="description" style="font-family:inherit;min-height:50px"></textarea></div>
  <button class="btn">Taak toevoegen</button>
</form></div>
</div>
</section>
<script src="{{ asset('js/tabs.js') }}?v=2" defer></script>
@endsection
