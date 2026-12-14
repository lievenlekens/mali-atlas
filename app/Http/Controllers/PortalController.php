<?php

namespace App\Http\Controllers;

use App\Models\Activity;
use App\Models\Plan;
use App\Services\BudgetCalculator;
use App\Support\Access;
use Illuminate\Http\Request;

/**
 * Wat klanten en partners zien. Niets dan wat gedeeld is; interne velden komen hier nooit in.
 * Medewerkers van Mali Media kunnen dit ook openen om te zien wat de klant ziet.
 */
class PortalController extends Controller
{
    public function index(Request $request)
    {
        $u = $request->user();
        $clients = Access::clients($u)->with(['plans' => fn ($q) => $q->whereNotNull('shared_at')->orderByDesc('year')->orderBy('name'), 'plans.markets'])->orderBy('name')->get();

        return view('portal.index', compact('clients'));
    }

    public function plan(Request $request, Plan $plan)
    {
        return view('portal.plan', $this->data($request, $plan, 'klantweergave bekeken'));
    }

    public function print(Request $request, Plan $plan)
    {
        $d = $this->data($request, $plan, 'klantafdruk gemaakt');

        return view('plans.print', $d + ['internal' => false]);
    }

    private function data(Request $request, Plan $plan, string $action): array
    {
        $u = $request->user();
        // Ook interne medewerkers zien hier exact de klantversie: alleen gedeelde plannen.
        abort_unless($plan->isShared() && Access::canSeePlan($u, $plan), 404);
        $plan->load(['client', 'markets.placements']);
        app()->setLocale(in_array($plan->client->language, ['nl', 'fr', 'en'], true) ? $plan->client->language : 'en');
        $calc = BudgetCalculator::for($plan);
        $rows = $calc->rows();
        $asClient = $u->isInternal() ? 'klant_beslisser' : Access::roleAt($u, $plan->client_id);
        $amounts = $u->isInternal() ? $plan->share_budget : Access::canSeeAmounts($u, $plan);
        if ($asClient === 'partner') {
            $rows = array_values(array_filter($rows, fn ($r) => $r['placement']->visible_to_partners));
        }
        $visibilities = $u->isInternal() ? ['klant', 'partner'] : Access::taskVisibilities($u, $plan);
        $tasks = $plan->tasks()->with('assignee')->whereIn('visibility', $visibilities ?: ['-'])->get();
        $decisionVis = $u->isInternal() ? ['klant'] : Access::canSeeDecisions($u, $plan);
        $decisions = $plan->decisions()->whereIn('visibility', $decisionVis ?: ['-'])->get();
        if (! $u->isInternal()) {
            Activity::record($action, $plan);
        }

        // Commissie: alleen als wij ze delen, alleen voor wie bedragen ziet, en nooit voor partners
        $commission = null;
        if ($plan->share_commission && $amounts && $asClient !== 'partner' && (float) $plan->commission_pct > 0) {
            $commission = ['months' => $calc->commissionByMonth(), 'settlements' => $plan->settlements()->get()->keyBy('month')];
        }

        // Bevestigde resultaten (nooit automatisch opgehaald) en gedeelde rapporten
        $results = \App\Models\Result::whereIn('placement_id', array_map(fn ($r) => $r['placement']->id, $rows))->get();
        $reports = $asClient === 'partner' ? collect() : $plan->reports()->where('visible_to_client', true)->get();

        $creatives = $asClient === 'partner' ? collect() : $plan->creatives()->where('visible', true)->with(['reactions' => fn ($q) => $q->where('user_id', $request->user()->id)])->get();
        $highlight = $asClient === 'partner' ? null : $plan->highlights()->where('visible', true)->get()->last();
        $benchmarks = collect(); // marktgemiddelden niet tonen aan klanten (beslissing Lieven 14-12-2026)

        return compact('plan', 'calc', 'rows', 'amounts', 'tasks', 'decisions', 'asClient', 'commission', 'results', 'reports', 'creatives', 'highlight', 'benchmarks');
    }

    /** Reactie van de klant op een advertentie: spreekt aan, liever niet, of een opmerking. Partners en het team reageren niet. */
    public function react(Request $request, \App\Models\AdCreative $creative)
    {
        $u = $request->user();
        $plan = $creative->plan;
        abort_unless(! $u->isInternal() && $creative->visible && $plan->isShared() && Access::canSeePlan($u, $plan) && Access::roleAt($u, $plan->client_id) !== 'partner', 404);
        $data = $request->validate(['reaction' => 'nullable|in:goed,minder,geen', 'comment' => 'nullable|string|max:1000']);
        $r = \App\Models\AdReaction::firstOrNew(['ad_creative_id' => $creative->id, 'user_id' => $u->id]);
        if ($request->has('reaction')) {
            $r->reaction = $data['reaction'] === 'geen' || $data['reaction'] === $r->reaction ? null : $data['reaction'];
        }
        if ($request->has('comment')) {
            $r->comment = trim((string) $data['comment']) ?: null;
        }
        if (! $r->reaction && ! $r->comment) {
            $r->exists && $r->delete();
        } else {
            $r->save();
        }
        \App\Models\Activity::record('reactie op advertentie', $plan, details: ($creative->channel ?? 'advertentie').' · '.$plan->monthName($creative->month).': '.($r->reaction ?? 'geen oordeel').($r->comment ? ' · "'.mb_substr($r->comment, 0, 80).'"' : ''));

        return redirect()->to(route('portal.plan', $plan).'#advertenties')->with('status', __('atlas.ads_thanks'));
    }
}
