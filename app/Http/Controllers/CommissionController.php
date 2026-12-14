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
        abort_unless($month >= 1 && $month <= 12, 404);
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
        Activity::record('commissie bijgewerkt', $plan, details: Plan::MONTHS[$month - 1].': factuur '.($s->partner_invoice_number ?: '–').', betaald '.($s->paid_on?->format('d-m-Y') ?: '–'));

        return redirect()->to(route('plans.show', $plan).'#commissie')->with('status', 'Commissie bewaard.');
    }

    /** Inkoopfacturen van de commissiepartner in Exact Online tonen, om aan een maand te koppelen. */
    public function exact(Request $request, Plan $plan)
    {
        $this->manage($request, $plan);
        $error = null;
        $invoices = [];
        $suppliers = [];
        $search = trim((string) $request->query('leverancier', $plan->commission_partner));
        if (! ExactOnline::connected()) {
            $error = 'Exact Online is nog niet gekoppeld.';
        } elseif ($search === '') {
            $error = 'Vul eerst in naar wie de commissie gaat (bij het plan), of zoek op een leveranciersnaam.';
        } else {
            try {
                $suppliers = ExactOnline::suppliers($search);
                $invoices = $suppliers ? ExactOnline::purchaseInvoices(array_column($suppliers, 'ID'), Carbon::create($plan->year, 1, 1)->subMonths(1)) : [];
            } catch (\Throwable $e) {
                report($e);
                $error = $e->getMessage();
            }
        }
        $linked = $plan->settlements()->whereNotNull('exact_entry_id')->pluck('month', 'exact_entry_id');

        return view('commission.exact', compact('plan', 'invoices', 'suppliers', 'search', 'error', 'linked'));
    }

    public function link(Request $request, Plan $plan)
    {
        $this->manage($request, $plan);
        $data = $request->validate([
            'month' => 'required|integer|min:1|max:12',
            'entry_id' => 'required|string|max:64',
            'their_ref' => 'nullable|string|max:100',
            'number' => 'nullable|string|max:50',
            'date' => 'nullable|date',
            'amount' => 'nullable|numeric',
            'open' => 'required|boolean',
            'paid_on' => 'nullable|date',
        ]);
        $s = CommissionSettlement::firstOrNew(['plan_id' => $plan->id, 'month' => $data['month']]);
        $s->fill([
            'partner_invoice_number' => $data['their_ref'] ?: $data['number'],
            'partner_invoice_date' => $data['date'],
            'partner_invoice_amount' => $data['amount'],
            'exact_entry_id' => $data['entry_id'],
            'exact_open' => (bool) $data['open'],
            'exact_checked_at' => now(),
        ]);
        if (! empty($data['paid_on'])) {
            $s->paid_on = $data['paid_on']; // betaaldatum uit Exact
        }
        $s->save();
        Activity::record('commissie gekoppeld aan Exact', $plan, details: Plan::MONTHS[$data['month'] - 1].': factuur '.$s->partner_invoice_number);

        return redirect()->to(route('plans.show', $plan).'#commissie')->with('status', 'Factuur '.$s->partner_invoice_number.' gekoppeld aan '.Plan::MONTHS[$data['month'] - 1].($s->paid_on ? ', betaald op '.$s->paid_on->format('d-m-Y').' (uit Exact).' : '. Zodra ze betaald is, haalt Atlas de datum uit Exact.'));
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
