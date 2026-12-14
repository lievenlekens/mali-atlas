<?php

namespace App\Http\Controllers;

use App\Models\Activity;
use App\Models\Client;
use App\Models\Plan;
use App\Models\User;
use App\Services\BudgetCalculator;
use App\Support\Access;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class PlanController extends Controller
{
    public function store(Request $request, Client $client)
    {
        $u = $request->user();
        abort_unless($u->isAdmin() || ($u->role === 'accountmanager' && Access::isTeam($u, $client)), 403);
        $data = $request->validate([
            'name' => 'required|string|max:150',
            'year' => 'required|integer|min:2020|max:2100',
            'start_month' => 'nullable|integer|between:1,12',
            'month_count' => 'nullable|integer|between:1,24',
            'total_budget' => 'required|numeric|min:0',
        ]);
        $data['start_month'] = $data['start_month'] ?? 1;
        $data['month_count'] = $data['month_count'] ?? 12;
        $plan = $client->plans()->create($data + ['status' => 'concept']);
        $plan->update(['season' => $plan->defaultSeason()]);
        Activity::record('plan aangemaakt', $plan);

        return redirect()->route('plans.show', $plan)->with('status', 'Plan aangemaakt. Voeg nu markten en kanalen toe.');
    }

    public function show(Request $request, Plan $plan)
    {
        $u = $request->user();
        abort_unless(Access::canSeePlan($u, $plan) && $u->isInternal(), 403);
        $plan->load(['client.users', 'markets.placements', 'decisions.user', 'tasks.assignee']);
        $calc = BudgetCalculator::for($plan);
        $canManage = Access::canManagePlan($u, $plan);
        $internal = Access::canSeeInternalFinance($u, $plan);
        $people = $plan->client->users->merge(User::where('role', 'beheerder')->get())->unique('id')->sortBy('name');

        return view('plans.show', compact('plan', 'calc', 'canManage', 'internal', 'people'));
    }

    public function update(Request $request, Plan $plan)
    {
        abort_unless(Access::canManagePlan($request->user(), $plan), 403);
        $data = $request->validate([
            'name' => 'required|string|max:150',
            'year' => 'required|integer|min:2020|max:2100',
            'start_month' => 'required|integer|between:1,12',
            'month_count' => 'required|integer|between:1,24',
            'total_budget' => 'required|numeric|min:0',
            'status' => ['required', Rule::in(array_keys(Plan::STATUSES))],
            'objectives' => 'nullable|string|max:5000',
            'season' => 'required|array',
            'season.*' => 'required|numeric|min:0|max:100',
            'commission_partner' => 'nullable|string|max:150',
            'commission_pct' => 'nullable|numeric|min:0|max:100',
            'invoice_mode' => 'required|in:gelijk,besteding',
            'share_commission' => 'nullable|boolean',
            'internal_notes' => 'nullable|string|max:5000',
            'reason' => 'nullable|string|max:500',
        ]);
        $before = (float) $plan->total_budget;
        $data['season'] = array_map('floatval', array_values($data['season']));
        // Andere periode: het seizoen past niet meer en wordt opnieuw berekend.
        $periodChanged = (int) $data['start_month'] !== $plan->startMonth() || (int) $data['month_count'] !== $plan->monthCount();
        if ($periodChanged || count($data['season']) !== (int) $data['month_count']) {
            $data['season'] = null;
        }
        $data['commission_pct'] = $data['commission_pct'] ?? 0;
        $data['share_commission'] = $request->boolean('share_commission');
        $plan->update(collect($data)->except('reason')->all());
        if ($data['season'] === null) {
            $plan->update(['season' => $plan->defaultSeason()]);
        }
        $details = abs($before - (float) $plan->total_budget) > 0.001 ? 'totaalbudget '.$before.' → '.$plan->total_budget : null;
        Activity::record('plan gewijzigd', $plan, details: trim(($details ?? '').' '.($data['reason'] ?? '')) ?: null);

        return back()->with('status', 'Plan bewaard.');
    }

    public function share(Request $request, Plan $plan)
    {
        abort_unless(Access::canManagePlan($request->user(), $plan), 403);
        $plan->forceFill(['shared_at' => now(), 'share_budget' => $request->boolean('share_budget')])->save();
        Activity::record('plan gedeeld met klant', $plan, details: $plan->share_budget ? 'met bedragen voor beslissers' : 'zonder bedragen');

        return back()->with('status', 'Het plan is gedeeld. Klanten met toegang zien het nu in hun omgeving.');
    }

    public function unshare(Request $request, Plan $plan)
    {
        abort_unless(Access::canManagePlan($request->user(), $plan), 403);
        $plan->forceFill(['shared_at' => null])->save();
        Activity::record('delen gestopt', $plan);

        return back()->with('status', 'Het plan is niet langer zichtbaar voor de klant.');
    }

    public function duplicate(Request $request, Plan $plan)
    {
        abort_unless(Access::canManagePlan($request->user(), $plan), 403);
        $copy = DB::transaction(function () use ($plan) {
            $plan->load('markets.placements');
            // Kopie voor het volgende jaar; een jaartal in de naam schuift mee
            $copy = $plan->replicate(['shared_at']);
            $copy->year = $plan->year + 1;
            $copy->name = str_contains($plan->name, (string) $plan->year)
                ? str_replace((string) $plan->year, (string) $copy->year, $plan->name)
                : $plan->name;
            $copy->status = 'concept';
            $copy->save();
            foreach ($plan->markets as $m) {
                $nm = $copy->markets()->create($m->only(['name', 'share_pct', 'position']));
                foreach ($m->placements as $p) {
                    $nm->placements()->create($p->only(['channel', 'media_partner', 'share_pct', 'cpm', 'cpc', 'management_fee', 'active_months', 'visible_to_partners', 'position']));
                }
            }

            return $copy;
        });
        Activity::record('plan gekopieerd', $copy, details: 'van plan #'.$plan->id);

        return redirect()->route('plans.show', $copy)->with('status', 'Kopie voor '.$copy->year.' gemaakt, met dezelfde markten en kanalen. Pas het budget aan.');
    }

    public function print(Request $request, Plan $plan)
    {
        $u = $request->user();
        abort_unless(Access::isTeam($u, $plan->client_id), 403);
        $plan->load(['client', 'markets.placements']);
        $calc = BudgetCalculator::for($plan);
        $internal = Access::canSeeInternalFinance($u, $plan) && $request->boolean('intern');
        Activity::record('afdruk gemaakt', $plan, details: $internal ? 'interne versie' : 'klantversie');

        return view('plans.print', ['plan' => $plan, 'calc' => $calc, 'amounts' => true, 'internal' => $internal, 'rows' => $calc->rows()]);
    }

    public function log(Request $request, Plan $plan)
    {
        abort_unless(Access::isTeam($request->user(), $plan->client_id), 403);
        $entries = \App\Models\Activity::with('user')->where('plan_id', $plan->id)->orderByDesc('id')->limit(500)->get();

        return view('plans.log', compact('plan', 'entries'));
    }
}
