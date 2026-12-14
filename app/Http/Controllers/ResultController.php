<?php

namespace App\Http\Controllers;

use App\Models\Activity;
use App\Models\Plan;
use App\Models\Report;
use App\Models\Result;
use App\Services\BudgetCalculator;
use App\Services\ReportReader;
use App\Services\ResultMatcher;
use App\Support\Access;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Maandrapporten opladen en de resultaten verwerken. Atlas haalt nooit zelf cijfers op:
 * het team laadt een rapport op, Atlas stelt voor, het team bevestigt.
 */
class ResultController extends Controller
{
    private function manage(Request $request, Plan $plan): void
    {
        abort_unless(Access::canManagePlan($request->user(), $plan), 403);
    }

    public function upload(Request $request, Plan $plan)
    {
        $this->manage($request, $plan);
        $data = $request->validate([
            'month' => 'required|integer|min:1|max:12',
            'title' => 'nullable|string|max:150',
            'file' => 'required|file|max:20480|mimes:pdf,csv,txt,xlsx',
            'visible_to_client' => 'nullable|boolean',
        ]);
        $file = $request->file('file');
        $ext = strtolower($file->getClientOriginalExtension());
        $path = $file->storeAs('reports/'.$plan->id, Str::random(32).'.'.$ext, 'local');
        $report = Report::create([
            'plan_id' => $plan->id, 'month' => $data['month'],
            'title' => $data['title'] ?: 'Rapport '.Plan::MONTHS[$data['month'] - 1].' '.$plan->year,
            'path' => $path, 'original_name' => mb_substr($file->getClientOriginalName(), 0, 250), 'size' => $file->getSize(),
            'visible_to_client' => $request->boolean('visible_to_client'), 'uploaded_by' => $request->user()->id,
        ]);
        Activity::record('rapport opgeladen', $plan, details: $report->title.' ('.$report->original_name.')');

        if ($report->readable()) {
            return redirect()->route('results.process', [$plan, $report]);
        }

        return redirect()->to(route('plans.show', $plan).'#resultaten')->with('status', 'Rapport bewaard. Een PDF leest Atlas niet: vul de cijfers van '.Plan::MONTHS[$data['month'] - 1].' hieronder in.');
    }

    /** Voorstel uit het rapport: per campagne de cijfers en het kanaal. Nog niets bewaard. */
    public function process(Request $request, Plan $plan, Report $report)
    {
        $this->manage($request, $plan);
        abort_unless($report->plan_id === $plan->id, 404);
        $plan->load('markets.placements');
        $rows = BudgetCalculator::for($plan)->rows();
        $error = null;
        $campaigns = [];
        try {
            $campaigns = ReportReader::campaigns(ReportReader::table(Storage::disk('local')->path($report->path), $report->extension()));
            $m = new ResultMatcher($rows);
            foreach ($campaigns as &$c) {
                $c['suggest'] = $m->suggest($c['name']);
            }
            unset($c);
            if (! $campaigns) {
                $error = 'Atlas vond geen campagnes met cijfers in dit bestand.';
            }
        } catch (\Throwable $e) {
            $error = $e->getMessage();
        }

        return view('results.process', compact('plan', 'report', 'rows', 'campaigns', 'error'));
    }

    public function confirm(Request $request, Plan $plan, Report $report)
    {
        $this->manage($request, $plan);
        abort_unless($report->plan_id === $plan->id, 404);
        $data = $request->validate([
            'month' => 'required|integer|min:1|max:12',
            'rows' => 'required|array',
            'rows.*.placement_id' => 'nullable|integer',
            'rows.*.impressions' => 'nullable|numeric|min:0',
            'rows.*.clicks' => 'nullable|numeric|min:0',
            'rows.*.reach' => 'nullable|numeric|min:0',
            'rows.*.spend' => 'nullable|numeric|min:0',
        ]);
        $valid = $plan->markets()->with('placements')->get()->flatMap->placements->pluck('id')->all();
        $sum = [];
        foreach ($data['rows'] as $r) {
            $pid = (int) ($r['placement_id'] ?? 0);
            if (! $pid || ! in_array($pid, $valid, true)) {
                continue;
            }
            foreach (['impressions', 'clicks', 'reach', 'spend'] as $f) {
                if (isset($r[$f]) && $r[$f] !== '') {
                    $sum[$pid][$f] = ($sum[$pid][$f] ?? 0) + (float) $r[$f];
                }
            }
        }
        if (! $sum) {
            return back()->withErrors(['rows' => 'Kies bij minstens één campagne een kanaal.']);
        }
        DB::transaction(function () use ($sum, $plan, $report, $data, $request) {
            foreach ($sum as $pid => $v) {
                Result::updateOrCreate(['placement_id' => $pid, 'month' => $data['month']], [
                    'plan_id' => $plan->id,
                    'impressions' => isset($v['impressions']) ? (int) round($v['impressions']) : null,
                    'clicks' => isset($v['clicks']) ? (int) round($v['clicks']) : null,
                    'reach' => isset($v['reach']) ? (int) round($v['reach']) : null,
                    'spend' => isset($v['spend']) ? round($v['spend'], 2) : null,
                    'report_id' => $report->id, 'confirmed_by' => $request->user()->id,
                ]);
            }
            $report->forceFill(['processed_at' => now(), 'month' => $data['month']])->save();
        });
        Activity::record('resultaten bevestigd', $plan, details: Plan::MONTHS[$data['month'] - 1].': '.count($sum).' kanaal/kanalen uit '.$report->title);

        return redirect()->to(route('plans.show', $plan).'#resultaten')->with('status', 'Resultaten van '.Plan::MONTHS[$data['month'] - 1].' bevestigd voor '.count($sum).' kanaal/kanalen.');
    }

    /** Cijfers van één maand met de hand invullen of verbeteren (bv. uit een PDF-rapport). */
    public function manual(Request $request, Plan $plan, int $month)
    {
        $this->manage($request, $plan);
        abort_unless($month >= 1 && $month <= 12, 404);
        $data = $request->validate([
            'r' => 'array', 'r.*.impressions' => 'nullable|integer|min:0', 'r.*.clicks' => 'nullable|integer|min:0',
            'r.*.reach' => 'nullable|integer|min:0', 'r.*.spend' => 'nullable|numeric|min:0',
        ]);
        $valid = $plan->markets()->with('placements')->get()->flatMap->placements->pluck('id')->all();
        $n = 0;
        foreach ($data['r'] ?? [] as $pid => $v) {
            if (! in_array((int) $pid, $valid, true)) {
                continue;
            }
            $v = array_map(fn ($x) => $x === '' ? null : $x, $v);
            if (collect($v)->filter(fn ($x) => $x !== null)->isEmpty()) {
                Result::where('placement_id', $pid)->where('month', $month)->delete();

                continue;
            }
            Result::updateOrCreate(['placement_id' => (int) $pid, 'month' => $month], $v + ['plan_id' => $plan->id, 'confirmed_by' => $request->user()->id]);
            $n++;
        }
        Activity::record('resultaten ingevuld', $plan, details: Plan::MONTHS[$month - 1].': '.$n.' kanaal/kanalen');

        return redirect()->to(route('plans.show', $plan).'?resultaten='.$month.'#resultaten')->with('status', 'Resultaten van '.Plan::MONTHS[$month - 1].' bewaard.');
    }

    public function toggle(Request $request, Plan $plan, Report $report)
    {
        $this->manage($request, $plan);
        abort_unless($report->plan_id === $plan->id, 404);
        $report->forceFill(['visible_to_client' => ! $report->visible_to_client])->save();
        Activity::record($report->visible_to_client ? 'rapport gedeeld met klant' : 'rapport niet meer gedeeld', $plan, details: $report->title);

        return redirect()->to(route('plans.show', $plan).'#resultaten');
    }

    public function destroy(Request $request, Plan $plan, Report $report)
    {
        $this->manage($request, $plan);
        abort_unless($report->plan_id === $plan->id, 404);
        Storage::disk('local')->delete($report->path);
        $report->delete(); // bevestigde resultaten blijven staan
        Activity::record('rapport verwijderd', $plan, details: $report->title);

        return redirect()->to(route('plans.show', $plan).'#resultaten')->with('status', 'Rapport verwijderd. Bevestigde cijfers blijven staan.');
    }

    /** Rapport downloaden: intern, of een klant als het rapport gedeeld is en hij het plan mag zien. */
    public function download(Request $request, Report $report)
    {
        $u = $request->user();
        $plan = $report->plan;
        $ok = $u->isInternal() ? Access::canSeePlan($u, $plan)
            : ($report->visible_to_client && $plan->isShared() && Access::canSeePlan($u, $plan) && Access::roleAt($u, $plan->client_id) !== 'partner');
        abort_unless($ok, 404);
        if (! $u->isInternal()) {
            Activity::record('rapport gedownload', $plan, details: $report->title);
        }

        return Storage::disk('local')->download($report->path, $report->original_name);
    }
}
