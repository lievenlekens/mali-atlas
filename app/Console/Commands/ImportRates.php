<?php

namespace App\Console\Commands;

use App\Models\Activity;
use App\Models\Plan;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Zet geplande CPM en CPC per markt en kanaal uit een nagekeken JSON-bestand. Zonder --uitvoeren toont het alleen wat er zou gebeuren.
 */
class ImportRates extends Command
{
    protected $signature = 'atlas:tarieven-import {bestand : Pad tegenover de projectmap} {--uitvoeren : Echt bewaren (anders alleen tonen)}';

    protected $description = 'Geplande aandelen, CPM en CPC per markt en kanaal uit een bestand zetten';

    public function handle(): int
    {
        $path = base_path($this->argument('bestand'));
        $data = is_file($path) ? json_decode(file_get_contents($path), true) : null;
        if (! is_array($data) || empty($data['rates'])) {
            $this->error('Bestand niet gevonden of onleesbaar. Niets gewijzigd.');

            return self::FAILURE;
        }
        $plans = Plan::where('name', $data['plan'])->where('year', (int) $data['year'])->get();
        if ($plans->count() !== 1) {
            $this->error('Verwacht precies één plan, gevonden: '.$plans->count().'. Niets gewijzigd.');

            return self::FAILURE;
        }
        $plan = $plans->first();
        $all = $plan->markets()->with('placements')->get()->flatMap(fn ($m) => $m->placements->map(fn ($p) => [$m, $p]));
        $todo = [];
        foreach ($data['rates'] as $r) {
            $hit = $all->first(fn ($x) => mb_strtolower($x[0]->name) === mb_strtolower($r['market']) && mb_strtolower($x[1]->channel) === mb_strtolower($r['channel']));
            if (! $hit && ! empty($r['nieuw'])) {
                // Nieuw kanaal in een bestaande markt.
                $m = $plan->markets()->whereRaw('LOWER(name) = ?', [mb_strtolower($r['market'])])->first();
                if (! $m) {
                    $this->error('Markt niet gevonden: '.$r['market'].'. Niets gewijzigd.');

                    return self::FAILURE;
                }
                $todo[] = [$m, new \App\Models\Placement(['channel' => $r['channel'], 'share_pct' => 0]), $r];

                continue;
            }
            if (! $hit) {
                $this->error('Niet gevonden: '.$r['market'].' · '.$r['channel'].'. Niets gewijzigd.');

                return self::FAILURE;
            }
            $todo[] = [$hit[0], $hit[1], $r];
        }
        // Aandelen per markt moeten na de wijziging op 100% uitkomen.
        foreach (collect($todo)->groupBy(fn ($t) => $t[0]->id) as $group) {
            $m = $group[0][0];
            $sum = $m->placements()->get()->sum(fn ($p) => (float) (collect($group)->first(fn ($t) => $t[1]->id === $p->id)[2]['share_pct'] ?? $p->share_pct))
                + collect($group)->filter(fn ($t) => ! $t[1]->exists)->sum(fn ($t) => (float) $t[2]['share_pct']);
            if (abs($sum - 100) > 0.01) {
                $this->error('Aandelen in '.$m->name.' komen uit op '.$sum.'% in plaats van 100%. Niets gewijzigd.');

                return self::FAILURE;
            }
        }
        $marketTodo = [];
        foreach ($data['markets'] ?? [] as $mr) {
            $m = $plan->markets()->where('name', $mr['market'])->first();
            if (! $m) {
                $this->error('Markt niet gevonden: '.$mr['market'].'. Niets gewijzigd.');

                return self::FAILURE;
            }
            $marketTodo[] = [$m, (float) $mr['share_pct']];
        }
        if ($marketTodo && abs(array_sum(array_column($marketTodo, 1)) - 100) > 0.01 && count($marketTodo) === $plan->markets()->count()) {
            $this->error('Markten komen niet uit op 100%. Niets gewijzigd.');

            return self::FAILURE;
        }
        foreach ($marketTodo as [$m, $share]) {
            $this->line(sprintf('Markt %-20s aandeel %6s → %s', $m->name, $m->share_pct, $share));
        }
        foreach ($todo as [$m, $p, $r]) {
            $this->line(sprintf('%-28s aandeel %6s → %-6s CPM %5s → %-5s  CPC %5s → %s', $p->channel.' · '.$m->name, $p->share_pct, $r['share_pct'] ?? '=', $p->cpm ?? '—', $r['cpm'] ?? '=', $p->cpc ?? '—', $r['cpc'] ?? '=').(isset($r['management_fee']) ? '  fee '.(float) $p->management_fee.' → '.$r['management_fee'] : ''));
        }
        if (! $this->option('uitvoeren')) {
            $this->warn('Alleen getoond. Bewaar met --uitvoeren.');

            return self::SUCCESS;
        }
        DB::transaction(function () use ($todo, $plan, $data, $marketTodo) {
            foreach ($marketTodo as [$m, $share]) {
                $old = $m->share_pct;
                $m->update(['share_pct' => $share]);
                Activity::record('markt gewijzigd', $plan, details: $m->name.': '.$old.'% → '.$share.'%. '.($data['reason'] ?? ''));
            }
            foreach ($todo as [$m, $p, $r]) {
                if (! $p->exists) {
                    $p = $m->placements()->create([
                        'channel' => $r['channel'], 'share_pct' => $r['share_pct'], 'cpm' => $r['cpm'] ?? null, 'cpc' => $r['cpc'] ?? null,
                        'season' => $r['season'] ?? null, 'active_months' => $r['active_months'] ?? null,
                        'management_fee' => $r['management_fee'] ?? 0, 'position' => (int) $m->placements()->max('position') + 1,
                    ]);
                    Activity::record('kanaal toegevoegd', $plan, details: $p->channel.' ('.$m->name.'): aandeel '.$p->share_pct.'%, CPM '.($p->cpm ?? '—').', CPC '.($p->cpc ?? '—').'. '.($data['reason'] ?? ''));

                    continue;
                }
                $old = 'aandeel '.$p->share_pct.'%, CPM '.($p->cpm ?? '—').', CPC '.($p->cpc ?? '—');
                $oldFee = (float) $p->management_fee;
                $p->update(array_filter(['share_pct' => $r['share_pct'] ?? null, 'cpm' => $r['cpm'] ?? null, 'cpc' => $r['cpc'] ?? null, 'season' => $r['season'] ?? null, 'management_fee' => $r['management_fee'] ?? null], fn ($v) => $v !== null));
                Activity::record('kanaal gewijzigd', $plan, details: $p->channel.' ('.$m->name.'): '.$old.' → aandeel '.$p->share_pct.'%, CPM '.($p->cpm ?? '—').', CPC '.($p->cpc ?? '—').(isset($r['season']) ? ', eigen seizoen '.implode('/', $r['season']) : '').(isset($r['management_fee']) ? ', management fee € '.$oldFee.' → € '.$p->management_fee.' per maand' : '').'. '.($data['reason'] ?? ''));
            }
        });
        $this->info('Bewaard: '.count($todo).' kanalen.');

        return self::SUCCESS;
    }
}
