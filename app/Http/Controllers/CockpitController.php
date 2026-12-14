<?php

namespace App\Http\Controllers;

use App\Models\Plan;
use App\Services\BudgetCalculator;
use App\Support\Access;
use Illuminate\Http\Request;

/**
 * Startscherm voor het team: per lopend plan wat aandacht vraagt.
 * Ontbrekende maandrapporten, commissie die nog gefactureerd of betaald moet worden, open en te late taken.
 */
class CockpitController extends Controller
{
    public function index(Request $request)
    {
        $u = $request->user();
        abort_unless($u->isInternal(), 403);
        $year = (int) now()->year;
        $clientIds = Access::clients($u)->pluck('id');
        $plans = Plan::with(['client', 'markets.placements', 'settlements', 'tasks'])
            ->whereIn('client_id', $clientIds)
            ->where(fn ($q) => $q->where('year', $year)->orWhere('status', 'actief'))
            ->where('status', '!=', 'afgesloten')
            ->orderBy('year')->get();

        $cards = [];
        $tot = ['reports' => 0, 'invoice' => 0, 'pay' => 0, 'tasks' => 0];
        foreach ($plans as $plan) {
            $calc = BudgetCalculator::for($plan);
            $rows = $calc->rows();
            $last = (int) $plan->year < $year ? 12 : ((int) $plan->year === $year ? now()->month - 1 : 0);
            $active = collect($rows)->flatMap(fn ($r) => $r['active'])->unique()->sort()->values();
            $withResults = $plan->results()->distinct()->pluck('month');
            $missing = $active->filter(fn ($m) => $m <= $last && ! $withResults->contains($m))->values();
            $items = [];
            if ($plan->status === 'concept' && (int) $plan->year <= $year + 1) {
                $items[] = ['kind' => 'info', 'text' => 'Nog in concept', 'link' => route('plans.show', $plan).'#instellingen'];
            }
            if (in_array($plan->status, ['actief', 'goedgekeurd'], true) && ! $plan->isShared()) {
                $items[] = ['kind' => 'warn', 'text' => 'Nog niet gedeeld met de klant', 'link' => route('plans.show', $plan).'#instellingen'];
            }
            if ($missing->isNotEmpty() && in_array($plan->status, ['actief', 'goedgekeurd'], true)) {
                $items[] = ['kind' => 'warn', 'text' => $missing->count() === 1 ? 'Rapport '.Plan::MONTHS[$missing->first() - 1].' nog niet opgeladen' : $missing->count().' rapporten nog niet opgeladen ('.$missing->map(fn ($m) => Plan::MONTHS[$m - 1])->join(', ').')', 'link' => route('plans.show', $plan).'#resultaten'];
                $tot['reports'] += $missing->count();
            }
            if ((float) $plan->commission_pct > 0 && count($rows)) {
                $cm = $calc->commissionByMonth($rows);
                $sets = $plan->settlements->keyBy('month');
                $notInvoiced = $active->filter(fn ($m) => $m <= $last && ! ($sets[$m]->partner_invoice_number ?? null) && ($cm[$m - 1] ?? 0) > 0)->values();
                $unpaid = $plan->settlements->filter(fn ($s) => $s->partner_invoice_number && ! $s->paid_on);
                if ($notInvoiced->isNotEmpty()) {
                    $items[] = ['kind' => 'money', 'text' => 'Commissie '.($plan->commission_partner ?: 'partner').' nog niet gefactureerd: '.$notInvoiced->map(fn ($m) => Plan::MONTHS[$m - 1])->join(', '), 'link' => route('plans.show', $plan).'#commissie'];
                    $tot['invoice'] += $notInvoiced->count();
                }
                if ($unpaid->isNotEmpty()) {
                    $amt = $unpaid->sum(fn ($s) => (float) $s->partner_invoice_amount);
                    $items[] = ['kind' => 'money', 'text' => $unpaid->count().' '.($unpaid->count() === 1 ? 'factuur' : 'facturen').' van '.($plan->commission_partner ?: 'partner').' nog niet betaald (€ '.number_format($amt, 0, ',', '.').')', 'link' => route('plans.show', $plan).'#commissie'];
                    $tot['pay'] += $unpaid->count();
                }
            }
            $open = $plan->tasks->where('status', '!=', 'klaar');
            $late = $open->filter(fn ($t) => $t->due_on && $t->due_on->isPast() && ! $t->due_on->isToday());
            if ($open->isNotEmpty()) {
                $items[] = ['kind' => $late->isNotEmpty() ? 'warn' : 'info', 'text' => $open->count().' open '.($open->count() === 1 ? 'taak' : 'taken').($late->isNotEmpty() ? ', waarvan '.$late->count().' te laat' : ''), 'link' => route('plans.show', $plan).'#beslissingen'];
                $tot['tasks'] += $open->count();
            }
            $cards[] = ['plan' => $plan, 'items' => $items, 'last' => $withResults->max(), 'weight' => collect($items)->sum(fn ($i) => ['warn' => 3, 'money' => 2, 'info' => 1][$i['kind']])];
        }
        usort($cards, fn ($a, $b) => $b['weight'] <=> $a['weight'] ?: strcmp($a['plan']->client->name, $b['plan']->client->name));

        return view('cockpit', compact('cards', 'tot'));
    }
}
