<?php

namespace App\Http\Controllers;

use App\Models\Activity;
use App\Models\CommissionSettlement;
use App\Models\Plan;
use App\Services\ExactOnline;
use App\Support\Access;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/** Commissie-afrekening per maand: factuur van de partner, betaald op, en opzoeken in Exact Online. */
class CommissionController extends Controller
{
    private function manage(Request $request, Plan $plan): void
    {
        abort_unless(Access::canManagePlan($request->user(), $plan) && Access::canSeeInternalFinance($request->user(), $plan), 403);
    }

    public function update(Request $request, Plan $plan, int $month)
    {
        $this->manage($request, $plan);
        abort_unless($month >= 1 && $month <= $plan->monthCount(), 404);
        $data = $request->validate([
            'partner_invoice_number' => 'nullable|string|max:100',
            'partner_invoice_date' => 'nullable|date',
            'partner_invoice_amount' => 'nullable|numeric|min:0|max:99999999',
            'paid_on' => 'nullable|date',
        ]);
        $s = CommissionSettlement::firstOrNew(['plan_id' => $plan->id, 'month' => $month]);
        if (($data['partner_invoice_number'] ?? null) !== $s->partner_invoice_number) {
            $s->exact_entry_id = null; // ander nummer: koppeling met Exact geldt niet meer
            $s->exact_open = null;
        }
        $s->fill($data)->save();
        Activity::record('commissie bijgewerkt', $plan, details: $plan->monthName($month).': factuur '.($s->partner_invoice_number ?: '–').', betaald '.($s->paid_on?->format('d-m-Y') ?: '–'));

        return redirect()->to(route('plans.show', $plan).'#commissie')->with('status', 'Commissie bewaard.');
    }

    /** Inkoopfacturen van de commissiepartner in Exact Online, per lijn, met een voorstel voor plan en maand. */
    public function exact(Request $request, Plan $plan)
    {
        $this->manage($request, $plan);
        $error = null;
        $invoices = [];
        $suppliers = [];
        $search = trim((string) $request->query('leverancier', $plan->commission_partner));
        $matcher = \App\Services\CommissionMatcher::forPartner($plan->commission_partner);
        $plans = $matcher->plans()->filter(fn ($p) => Access::canManagePlan($request->user(), $p))->values();
        if (! ExactOnline::connected()) {
            $error = 'Exact Online is nog niet gekoppeld.';
        } elseif ($search === '') {
            $error = 'Vul eerst in naar wie de commissie gaat (bij het plan), of zoek op een leveranciersnaam.';
        } else {
            try {
                $suppliers = ExactOnline::suppliers($search);
                $since = Carbon::create($plans->min('year') ?? $plan->year, 1, 1)->subMonths(1);
                $invoices = $suppliers ? ExactOnline::purchaseInvoices(array_column($suppliers, 'ID'), $since) : [];
                $lines = $invoices ? ExactOnline::purchaseLines(array_column($invoices, 'id')) : [];
                foreach ($invoices as &$inv) {
                    $inv['lines'] = $lines[$inv['id']] ?? [['id' => null, 'line' => 1, 'description' => $inv['description'], 'amount' => $inv['amount']]];
                    foreach ($inv['lines'] as &$l) {
                        // Bij meer lijnen telt alleen de lijn zelf; anders ook de omschrijving van de factuur
                        $l['suggest'] = count($inv['lines']) > 1
                            ? $matcher->suggest($l['description'], $inv['date'], false)
                            : $matcher->suggest($l['description'].' '.$inv['description'], $inv['date']);
                    }
                }
                unset($inv, $l);
            } catch (\Throwable $e) {
                report($e);
                $error = $e->getMessage();
            }
        }
        // Wat al gekoppeld is: per lijn (of per factuur bij oudere koppelingen)
        $linked = \App\Models\CommissionSettlement::with('plan')->whereIn('plan_id', $plans->pluck('id'))->whereNotNull('exact_entry_id')->get();

        return view('commission.exact', compact('plan', 'plans', 'invoices', 'suppliers', 'search', 'error', 'linked'));
    }

    public function link(Request $request, Plan $plan)
    {
        $this->manage($request, $plan);
        $rows = $request->input('lines');
        if (! is_array($rows)) {
            $rows = [$request->only(['plan_id', 'month', 'entry_id', 'line_id', 'line_description', 'their_ref', 'number', 'date', 'amount', 'open', 'paid_on']) + ['pick' => 1]];
        }
        $done = [];
        foreach ($rows as $row) {
            if (empty($row['pick']) || empty($row['plan_id']) || empty($row['month'])) {
                continue;
            }
            $v = validator($row, [
                'plan_id' => 'required|integer|exists:plans,id', 'month' => ['required', 'regex:/^(?:[1-9]|1[0-2]|q[1-4])$/'],
                'entry_id' => 'required|string|max:64', 'line_id' => 'nullable|string|max:64', 'line_description' => 'nullable|string|max:255',
                'their_ref' => 'nullable|string|max:100', 'number' => 'nullable|string|max:50', 'date' => 'nullable|date',
                'amount' => 'nullable|numeric', 'open' => 'required|boolean', 'paid_on' => 'nullable|date',
            ])->validate();
            $target = Plan::findOrFail($v['plan_id']);
            abort_unless(Access::canManagePlan($request->user(), $target), 403);
            // Een kwartaal verdeelt het bedrag gelijk over de drie maanden
            $months = array_values(array_filter(array_map(fn ($m) => $target->indexOfCalendarMonth($m), \App\Services\CommissionMatcher::monthsOf($v['month']))));
            if (! $months) {
                continue;
            }
            foreach ($months as $month) {
                $part = $v['amount'] === null ? null : round((float) $v['amount'] / count($months), 2);
                $s = CommissionSettlement::firstOrNew(['plan_id' => $target->id, 'month' => $month]);
                // Twee lijnen van dezelfde factuur voor hetzelfde plan en dezelfde maand: bedragen optellen
                $sameInvoice = $s->exists && $s->exact_entry_id === $v['entry_id'] && $s->exact_line_id && $s->exact_line_id !== $v['line_id']
                    && ! in_array($v['line_id'], explode(',', (string) $s->exact_line_id), true);
                $s->fill([
                    'partner_invoice_number' => $v['their_ref'] ?: $v['number'],
                    'partner_invoice_date' => $v['date'],
                    'partner_invoice_amount' => $sameInvoice ? (float) $s->partner_invoice_amount + $part : $part,
                    'exact_entry_id' => $v['entry_id'],
                    'exact_line_id' => $sameInvoice ? $s->exact_line_id.','.$v['line_id'] : $v['line_id'],
                    'exact_line_description' => mb_substr($sameInvoice ? $s->exact_line_description.' + '.$v['line_description'] : (string) $v['line_description'], 0, 255),
                    'exact_open' => (bool) $v['open'],
                    'exact_checked_at' => now(),
                ]);
                if (! empty($v['paid_on'])) {
                    $s->paid_on = $v['paid_on'];
                }
                $s->save();
                Activity::record('commissie gekoppeld aan Exact', $target, details: $target->monthName($month).': factuur '.$s->partner_invoice_number.' · '.$v['line_description']);
            
            }
            $done[] = $target->name.' '.$target->year.' '.(count($months) > 1 ? strtoupper($v['month']) : $target->monthName($months[0]));
        }
        if (! $done) {
            return back()->withErrors(['exact' => 'Niets gekoppeld: kies bij minstens één lijn een plan en een maand.']);
        }

        return redirect()->route('commission.exact', $plan)->with('status', count($done).' gekoppeld: '.implode(', ', $done).'.');
    }

    /** Stand van de gekoppelde facturen opnieuw ophalen uit Exact (open of betaald). */
    public function refresh(Request $request, Plan $plan)
    {
        $this->manage($request, $plan);
        try {
            $suppliers = ExactOnline::suppliers((string) $plan->commission_partner);
            $byId = collect(ExactOnline::purchaseInvoices(array_column($suppliers, 'ID'), Carbon::create($plan->year, 1, 1)->subMonths(1)))->keyBy('id');
        } catch (\Throwable $e) {
            report($e);

            return redirect()->to(route('plans.show', $plan).'#commissie')->withErrors(['exact' => $e->getMessage()]);
        }
        $n = 0;
        foreach ($plan->settlements()->whereNotNull('exact_entry_id')->get() as $s) {
            if ($inv = $byId->get($s->exact_entry_id)) {
                $s->forceFill(['exact_open' => $inv['open'], 'exact_checked_at' => now()]);
                if (! $s->paid_on && $inv['paid_on']) {
                    $s->paid_on = $inv['paid_on']; // een zelf ingevulde datum blijft staan
                }
                $s->save();
                $n++;
            }
        }

        return redirect()->to(route('plans.show', $plan).'#commissie')->with('status', $n.' factuur/facturen nagekeken in Exact Online.');
    }
}
