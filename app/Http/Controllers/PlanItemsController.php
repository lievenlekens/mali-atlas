<?php

namespace App\Http\Controllers;

use App\Models\Activity;
use App\Models\Market;
use App\Models\Placement;
use App\Models\Plan;
use App\Models\Task;
use App\Support\Access;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Markten, kanalen, beslissingen en taken binnen een plan. */
class PlanItemsController extends Controller
{
    public function storeMarket(Request $request, Plan $plan)
    {
        $this->manage($request, $plan);
        $data = $request->validate(['name' => 'required|string|max:100', 'share_pct' => 'required|numeric|min:0|max:100']);
        $m = $plan->markets()->create($data + ['position' => $plan->markets()->count()]);
        Activity::record('markt toegevoegd', $plan, details: $m->name.' '.$m->share_pct.'%');

        return back()->with('status', 'Markt toegevoegd.');
    }

    public function updateMarket(Request $request, Market $market)
    {
        $this->manage($request, $market->plan);
        $data = $request->validate(['name' => 'required|string|max:100', 'share_pct' => 'required|numeric|min:0|max:100']);
        $old = $market->share_pct;
        $market->update($data);
        Activity::record('markt gewijzigd', $market->plan, details: $market->name.': '.$old.'% → '.$market->share_pct.'%');

        return back()->with('status', 'Markt bewaard.');
    }

    /** Alle markten en kanalen van een plan in één keer bewaren. Alleen wat echt veranderde, komt in het logboek. */
    public function updateAll(Request $request, Plan $plan)
    {
        $this->manage($request, $plan);
        $data = $request->validate([
            'markets' => 'array',
            'markets.*.name' => 'required|string|max:100',
            'markets.*.share_pct' => 'required|numeric|min:0|max:100',
            'placements' => 'array',
            'placements.*.channel' => 'required|string|max:150',
            'placements.*.media_partner' => 'nullable|string|max:150',
            'placements.*.share_pct' => 'required|numeric|min:0|max:100',
            'placements.*.cpm' => 'nullable|numeric|min:0',
            'placements.*.cpc' => 'nullable|numeric|min:0',
            'placements.*.management_fee' => 'nullable|numeric|min:0',
            'placements.*.active_months' => 'nullable|array',
            'placements.*.active_months.*' => 'integer|between:1,'.$plan->monthCount(),
            'placements.*.season' => 'nullable|array|size:'.$plan->monthCount(),
            'placements.*.season.*' => 'nullable|numeric|min:0|max:1000',
        ]);
        $markets = $plan->markets()->with('placements')->get();
        $changes = [];
        $n = $plan->monthCount();
        DB::transaction(function () use ($data, $markets, &$changes, $n) {
            foreach ($markets as $m) {
                if (isset($data['markets'][$m->id])) {
                    $m->fill($data['markets'][$m->id]);
                    if ($m->isDirty()) {
                        $changes[] = $m->name.': '.collect($m->getDirty())->map(fn ($v, $k) => $k.' '.$m->getOriginal($k).' → '.$v)->join(', ');
                        $m->save();
                    }
                }
                foreach ($m->placements as $p) {
                    if (! isset($data['placements'][$p->id])) {
                        continue;
                    }
                    $in = $data['placements'][$p->id];
                    $months = array_values(array_unique(array_map('intval', $in['active_months'] ?? [])));
                    sort($months);
                    $p->fill([
                        'channel' => $in['channel'],
                        'media_partner' => $in['media_partner'] ?? null,
                        'share_pct' => $in['share_pct'],
                        'cpm' => $in['cpm'] ?? null,
                        'cpc' => $in['cpc'] ?? null,
                        'management_fee' => $in['management_fee'] ?? 0,
                        'active_months' => (count($months) === 0 || count($months) === $n) ? null : $months,
                        'visible_to_partners' => ! empty($in['visible_to_partners']),
                        'season' => $this->seasonOf($in['season'] ?? null, $n),
                    ]);
                    if ($p->isDirty()) {
                        $changes[] = $m->name.' · '.$p->getOriginal('channel').': '.collect($p->getDirty())->keys()->map(fn ($k) => ['share_pct' => 'aandeel', 'cpm' => 'CPM', 'cpc' => 'CPC', 'management_fee' => 'management fee', 'active_months' => 'maanden', 'season' => 'seizoen', 'visible_to_partners' => 'zichtbaarheid', 'media_partner' => 'mediapartner', 'channel' => 'naam'][$k] ?? $k)->join(', ');
                        $p->save();
                    }
                }
            }
        });
        foreach ($changes as $c) {
            Activity::record('kanaal gewijzigd', $plan, details: $c);
        }

        return back()->with('status', $changes ? count($changes).' '.(count($changes) === 1 ? 'wijziging' : 'wijzigingen').' bewaard.' : 'Niets gewijzigd.');
    }

    /** Eigen seizoen van een kanaal: één gewicht per planmaand, of null als alles leeg of nul is. */
    private function seasonOf(?array $in, int $n = 12): ?array
    {
        if (! $in || count($in) !== $n) {
            return null;
        }
        $vals = array_map(fn ($v) => $v === null || $v === '' ? null : round((float) $v, 2), array_values($in));
        if (in_array(null, $vals, true) || array_sum($vals) <= 0) {
            return null;
        }

        return $vals;
    }

    public function destroyMarket(Request $request, Market $market)
    {
        $this->manage($request, $market->plan);
        Activity::record('markt verwijderd', $market->plan, details: $market->name);
        $market->delete();

        return back()->with('status', 'Markt verwijderd.');
    }

    public function storePlacement(Request $request, Market $market)
    {
        $this->manage($request, $market->plan);
        $p = $market->placements()->create($this->placementData($request, $market->plan->monthCount()) + ['position' => $market->placements()->count()]);
        Activity::record('kanaal toegevoegd', $market->plan, details: $market->name.' · '.$p->channel);

        return back()->with('status', 'Kanaal toegevoegd.');
    }

    public function updatePlacement(Request $request, Placement $placement)
    {
        $plan = $placement->market->plan;
        $this->manage($request, $plan);
        $old = $placement->share_pct;
        $placement->update($this->placementData($request, $plan->monthCount()));
        Activity::record('kanaal gewijzigd', $plan, details: $placement->channel.': '.$old.'% → '.$placement->share_pct.'%');

        return back()->with('status', 'Kanaal bewaard.');
    }

    /** Opvolging: geboekt, gefactureerd en gerealiseerd (alleen intern te bewerken). */
    public function trackPlacement(Request $request, Placement $placement)
    {
        $plan = $placement->market->plan;
        $this->manage($request, $plan);
        $data = $request->validate([
            'booked_amount' => 'nullable|numeric|min:0|max:99999999',
            'invoiced_amount' => 'nullable|numeric|min:0|max:99999999',
            'realised_amount' => 'nullable|numeric|min:0|max:99999999',
        ]);
        $placement->forceFill($data + ['tracked_on' => now()->toDateString()])->save();
        Activity::record('opvolging bijgewerkt', $plan, details: $placement->channel.': geboekt '.($data['booked_amount'] ?? '–').', gefactureerd '.($data['invoiced_amount'] ?? '–').', gerealiseerd '.($data['realised_amount'] ?? '–'));

        return back()->with('status', 'Opvolging bewaard.')->withFragment('opvolging');
    }

    public function destroyPlacement(Request $request, Placement $placement)
    {
        $plan = $placement->market->plan;
        $this->manage($request, $plan);
        Activity::record('kanaal verwijderd', $plan, details: $placement->channel);
        $placement->delete();

        return back()->with('status', 'Kanaal verwijderd.');
    }

    public function storeDecision(Request $request, Plan $plan)
    {
        abort_unless(Access::isTeam($request->user(), $plan->client_id), 403);
        $data = $request->validate([
            'decided_on' => 'required|date',
            'title' => 'required|string|max:200',
            'reason' => 'nullable|string|max:5000',
            'decided_by' => 'nullable|string|max:150',
            'budget_impact' => 'nullable|numeric',
            'visibility' => 'required|in:intern,klant',
        ]);
        $plan->decisions()->create($data + ['user_id' => $request->user()->id]);
        Activity::record('beslissing genoteerd', $plan, details: $data['title']);

        return back()->with('status', 'Beslissing genoteerd.');
    }

    public function storeTask(Request $request, Plan $plan)
    {
        abort_unless(Access::isTeam($request->user(), $plan->client_id), 403);
        $data = $request->validate([
            'title' => 'required|string|max:200',
            'description' => 'nullable|string|max:5000',
            'due_on' => 'nullable|date',
            'assignee_id' => 'nullable|exists:users,id',
            'visibility' => ['required', Rule::in(array_keys(Task::VISIBILITY))],
        ]);
        $plan->tasks()->create($data + ['created_by' => $request->user()->id, 'status' => 'open']);
        Activity::record('taak toegevoegd', $plan, details: $data['title']);

        return back()->with('status', 'Taak toegevoegd.');
    }

    public function updateTask(Request $request, Task $task)
    {
        abort_unless(Access::isTeam($request->user(), $task->plan->client_id), 403);
        $data = $request->validate(['status' => ['required', Rule::in(array_keys(Task::STATUSES))]]);
        $task->update($data);
        Activity::record('taak '.$data['status'], $task->plan, details: $task->title);

        return back()->with('status', 'Taak bijgewerkt.');
    }

    private function manage(Request $request, Plan $plan): void
    {
        abort_unless(Access::canManagePlan($request->user(), $plan), 403);
    }

    private function placementData(Request $request, int $n = 12): array
    {
        $data = $request->validate([
            'channel' => 'required|string|max:150',
            'media_partner' => 'nullable|string|max:150',
            'share_pct' => 'required|numeric|min:0|max:100',
            'cpm' => 'nullable|numeric|min:0',
            'cpc' => 'nullable|numeric|min:0',
            'management_fee' => 'nullable|numeric|min:0',
            'active_months' => 'nullable|array',
            'active_months.*' => 'integer|between:1,'.$n,
        ]);
        $data['management_fee'] = $data['management_fee'] ?? 0;
        $data['visible_to_partners'] = $request->boolean('visible_to_partners');
        $months = array_values(array_unique(array_map('intval', $data['active_months'] ?? [])));
        sort($months);
        // Geen enkele of alle maanden aangevinkt = de hele periode.
        $data['active_months'] = (count($months) === 0 || count($months) === $n) ? null : $months;

        return $data;
    }
}
