<?php

namespace App\Http\Controllers;

use App\Models\Activity;
use App\Models\AdCreative;
use App\Models\Plan;
use App\Models\Report;
use App\Models\Result;
use App\Services\BudgetCalculator;
use App\Services\PptxReport;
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
            'month' => 'required|integer|min:1|max:'.$plan->monthCount(),
            'title' => 'nullable|string|max:150',
            'file' => 'required|file|max:40960|mimes:pdf,csv,txt,xlsx,pptx',
            'visible_to_client' => 'nullable|boolean',
        ]);
        $file = $request->file('file');
        $ext = strtolower($file->getClientOriginalExtension());
        $path = $file->storeAs('reports/'.$plan->id, Str::random(32).'.'.$ext, 'local');
        $report = Report::create([
            'plan_id' => $plan->id, 'month' => $data['month'],
            'title' => $data['title'] ?: 'Rapport '.$plan->monthWithYear($data['month']),
            'path' => $path, 'original_name' => mb_substr($file->getClientOriginalName(), 0, 250), 'size' => $file->getSize(),
            'visible_to_client' => $request->boolean('visible_to_client'), 'uploaded_by' => $request->user()->id,
        ]);
        Activity::record('rapport opgeladen', $plan, details: $report->title.' ('.$report->original_name.')');

        if ($report->readable()) {
            return redirect()->route('results.process', [$plan, $report]);
        }

        return redirect()->to(route('plans.show', $plan).'#resultaten')->with('status', 'Rapport bewaard. Een PDF leest Atlas niet: vul de cijfers van '.$plan->monthName($data['month']).' hieronder in.');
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
        $checks = [];
        $month = $report->month;
        $creatives = 0;
        try {
            $file = Storage::disk('local')->path($report->path);
            if ($report->extension() === 'pptx') {
                $pptx = new PptxReport($file);
                $read = $pptx->read();
                [$campaigns, $checks] = [$read['campaigns'], $read['checks']];
                $month = ($read['month'] ? $plan->indexOfCalendarMonth((int) $read['month']) : null) ?: $month;
                $creatives = count($pptx->creatives());
            } else {
                $campaigns = ReportReader::campaigns(ReportReader::table($file, $report->extension()));
            }
            $m = new ResultMatcher($rows);
            foreach ($campaigns as &$c) {
                $c['suggest'] = $this->byHint($rows, $c['hint'] ?? null) ?? $m->suggest($c['name']);
            }
            unset($c);
            if (! $campaigns) {
                $error = 'Atlas vond geen campagnes met cijfers in dit bestand.';
            }
        } catch (\Throwable $e) {
            $error = $e->getMessage();
        }

        $existing = $month ? Result::where('plan_id', $plan->id)->where('month', $month)->count() : 0;

        return view('results.process', compact('plan', 'report', 'rows', 'campaigns', 'error', 'checks', 'month', 'creatives', 'existing'));
    }

    /** Kanaal en markt die het rapport zelf aangeeft (bv. "BENL Facebook Video" = Facebook video in België). */
    private function byHint(array $rows, ?array $hint): ?array
    {
        if (! $hint) {
            return null;
        }
        $norm = fn ($s) => mb_strtolower(\Illuminate\Support\Str::ascii((string) $s));
        foreach ($rows as $r) {
            if ($norm($r['placement']->channel) === $norm($hint['channel']) && $norm($r['market']->name) === $norm($hint['market'])) {
                return ['placement_id' => $r['placement']->id, 'sure' => true];
            }
        }

        return null;
    }

    public function confirm(Request $request, Plan $plan, Report $report)
    {
        $this->manage($request, $plan);
        abort_unless($report->plan_id === $plan->id, 404);
        // Alleen de advertenties bewaren; de bevestigde cijfers van die maand blijven zoals ze zijn.
        if ($request->input('mode') === 'ads') {
            $month = (int) $request->validate(['month' => 'required|integer|min:1|max:'.$plan->monthCount()])['month'];
            $n = $report->extension() === 'pptx' ? $this->saveCreatives($plan, $report, $month) : 0;
            $this->saveBenchmarks($plan, $report, $month);
            $report->forceFill(['processed_at' => now(), 'month' => $month])->save();

            return redirect()->to(route('plans.show', $plan).'#advertenties')->with('status', $n.' advertenties toegevoegd bij '.$plan->monthName($month).'. De cijfers zijn niet gewijzigd.');
        }
        $data = $request->validate([
            'month' => 'required|integer|min:1|max:'.$plan->monthCount(),
            'rows' => 'required|array',
            'rows.*.placement_id' => 'nullable|integer',
            'rows.*.impressions' => 'nullable|numeric|min:0',
            'rows.*.clicks' => 'nullable|numeric|min:0',
            'rows.*.reach' => 'nullable|numeric|min:0',
            'rows.*.spend' => 'nullable|numeric|min:0',
            'rows.*.cpm' => 'nullable|numeric|min:0|max:1000',
            'rows.*.cpc' => 'nullable|numeric|min:0|max:1000',
            'creatives' => 'nullable|boolean',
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
            // CPM gewogen op views, CPC gewogen op kliks
            if (! empty($r['cpm']) && ! empty($r['impressions'])) {
                $sum[$pid]['_cpm'][] = [(float) $r['cpm'], (float) $r['impressions']];
            }
            if (! empty($r['cpc']) && ! empty($r['clicks'])) {
                $sum[$pid]['_cpc'][] = [(float) $r['cpc'], (float) $r['clicks']];
            }
        }
        $avg = fn ($pairs) => $pairs ? round(array_sum(array_map(fn ($x) => $x[0] * $x[1], $pairs)) / max(1, array_sum(array_column($pairs, 1))), 3) : null;
        if (! $sum) {
            return back()->withErrors(['rows' => 'Kies bij minstens één campagne een kanaal.']);
        }
        DB::transaction(function () use ($sum, $plan, $report, $data, $request, $avg) {
            foreach ($sum as $pid => $v) {
                Result::updateOrCreate(['placement_id' => $pid, 'month' => $data['month']], [
                    'plan_id' => $plan->id,
                    'impressions' => isset($v['impressions']) ? (int) round($v['impressions']) : null,
                    'clicks' => isset($v['clicks']) ? (int) round($v['clicks']) : null,
                    'reach' => isset($v['reach']) ? (int) round($v['reach']) : null,
                    'spend' => isset($v['spend']) ? round($v['spend'], 2) : null,
                    'cpm' => $avg($v['_cpm'] ?? []),
                    'cpc' => $avg($v['_cpc'] ?? []),
                    'report_id' => $report->id, 'confirmed_by' => $request->user()->id,
                ]);
            }
            $report->forceFill(['processed_at' => now(), 'month' => $data['month']])->save();
        });
        Activity::record('resultaten bevestigd', $plan, details: $plan->monthName($data['month']).': '.count($sum).' kanaal/kanalen uit '.$report->title);
        $n = $report->extension() === 'pptx' && $request->boolean('creatives') ? $this->saveCreatives($plan, $report, (int) $data['month']) : 0;
        $this->saveBenchmarks($plan, $report, (int) $data['month']);

        return redirect()->to(route('plans.show', $plan).'#resultaten')->with('status', 'Resultaten van '.$plan->monthName($data['month']).' bevestigd voor '.count($sum).' kanaal/kanalen.'.($n ? ' '.$n.' advertenties toegevoegd.' : ''));
    }

    /** Marktgemiddelden uit het rapport bij de maand zetten (vervangt die van dezelfde maand). */
    private function saveBenchmarks(Plan $plan, Report $report, int $month): void
    {
        if ($report->extension() !== 'pptx') {
            return;
        }
        try {
            $list = (new PptxReport(Storage::disk('local')->path($report->path)))->benchmarks();
        } catch (\Throwable) {
            return;
        }
        foreach ($list as $b) {
            \App\Models\Benchmark::updateOrCreate(['plan_id' => $plan->id, 'month' => $month, 'channel' => $b['channel'], 'metric' => $b['metric']],
                ['report_id' => $report->id, 'market' => $b['market'], 'value' => $b['value'], 'source' => $b['source']]);
        }
    }

    /** Advertentiebeelden uit het rapport bewaren; bestaande beelden van dezelfde maand worden vervangen. */
    private function saveCreatives(Plan $plan, Report $report, int $month): int
    {
        try {
            $pptx = new PptxReport(Storage::disk('local')->path($report->path));
            $list = $pptx->creatives();
        } catch (\Throwable) {
            return 0;
        }
        // Eén set advertenties per maand: een nieuw rapport voor dezelfde maand vervangt de vorige beelden.
        foreach (AdCreative::where('plan_id', $plan->id)->where(fn ($q) => $q->where('report_id', $report->id)->orWhere('month', $month))->get() as $old) {
            Storage::disk('local')->delete($old->path);
            $old->delete();
        }
        $n = 0;
        // Bij videokanalen is een stilstaand beeld uit het rapport weinig zeggend: die slaan we over.
        $list = array_values(array_filter($list, fn ($c) => ! str_contains(mb_strtolower((string) $c['channel']), 'video')));
        foreach ($list as $i => $c) {
            $jpg = $pptx->jpeg($c['media']);
            if (! $jpg) {
                continue;
            }
            $path = 'creatives/'.$plan->id.'/'.$report->id.'/'.($i + 1).'.jpg';
            Storage::disk('local')->put($path, $jpg);
            $size = @getimagesizefromstring($jpg) ?: [null, null];
            AdCreative::create(['plan_id' => $plan->id, 'report_id' => $report->id, 'month' => $month, 'channel' => $c['channel'], 'market' => $c['market'],
                'caption' => $c['caption'] ? mb_substr($c['caption'], 0, 500) : null, 'path' => $path, 'width' => $size[0], 'height' => $size[1], 'position' => $i]);
            $n++;
        }
        if ($n) {
            Activity::record('advertenties toegevoegd', $plan, details: $n.' beelden uit '.$report->title);
        }

        return $n;
    }

    /** Advertentiebeeld tonen: intern, of een klant (geen partner) die het plan mag zien, als het beeld zichtbaar is. */
    public function creative(Request $request, AdCreative $creative)
    {
        $u = $request->user();
        $plan = $creative->plan;
        $ok = $u->isInternal() ? Access::canSeePlan($u, $plan)
            : ($creative->visible && $plan->isShared() && Access::canSeePlan($u, $plan) && Access::roleAt($u, $plan->client_id) !== 'partner');
        abort_unless($ok && Storage::disk('local')->exists($creative->path), 404);

        return response(Storage::disk('local')->get($creative->path), 200, ['Content-Type' => 'image/jpeg', 'Cache-Control' => 'private, max-age=86400']);
    }

    /** Hoogtepunten van een maand bewaren (tekst per regel) en al dan niet tonen aan de klant. */
    public function saveHighlight(Request $request, Plan $plan, int $month)
    {
        $this->manage($request, $plan);
        abort_unless($month >= 1 && $month <= $plan->monthCount(), 404);
        $data = $request->validate(['body' => 'nullable|string|max:3000', 'visible' => 'nullable|boolean']);
        $body = trim((string) ($data['body'] ?? ''));
        if ($body === '') {
            \App\Models\Highlight::where('plan_id', $plan->id)->where('month', $month)->delete();
        } else {
            \App\Models\Highlight::updateOrCreate(['plan_id' => $plan->id, 'month' => $month], ['body' => $body, 'visible' => $request->boolean('visible'), 'updated_by' => $request->user()->id]);
        }
        Activity::record('hoogtepunten bewaard', $plan, details: $plan->monthName($month).($request->boolean('visible') ? ', zichtbaar voor de klant' : ', nog niet zichtbaar'));

        return redirect()->to(route('plans.show', $plan).'?resultaten='.$month.'#resultaten')->with('status', 'Hoogtepunten van '.$plan->monthName($month).' bewaard'.($request->boolean('visible') ? ' en zichtbaar voor de klant.' : '.'));
    }

    public function toggleCreative(Request $request, Plan $plan, AdCreative $creative)
    {
        $this->manage($request, $plan);
        abort_unless($creative->plan_id === $plan->id, 404);
        $creative->forceFill(['visible' => ! $creative->visible])->save();

        return redirect()->to(route('plans.show', $plan).'#advertenties')->with('status', $creative->visible ? 'Advertentie weer zichtbaar voor de klant.' : 'Advertentie verborgen voor de klant.');
    }

    /** Cijfers van één maand met de hand invullen of verbeteren (bv. uit een PDF-rapport). */
    public function manual(Request $request, Plan $plan, int $month)
    {
        $this->manage($request, $plan);
        abort_unless($month >= 1 && $month <= $plan->monthCount(), 404);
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
        Activity::record('resultaten ingevuld', $plan, details: $plan->monthName($month).': '.$n.' kanaal/kanalen');

        return redirect()->to(route('plans.show', $plan).'?resultaten='.$month.'#resultaten')->with('status', 'Resultaten van '.$plan->monthName($month).' bewaard.');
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
