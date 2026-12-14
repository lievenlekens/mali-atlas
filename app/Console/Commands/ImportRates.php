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

    protected $description = 'Geplande CPM en CPC per markt en kanaal uit een bestand zetten';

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
            if (! $hit) {
                $this->error('Niet gevonden: '.$r['market'].' · '.$r['channel'].'. Niets gewijzigd.');

                return self::FAILURE;
            }
            $todo[] = [$hit[0], $hit[1], $r];
        }
        foreach ($todo as [$m, $p, $r]) {
            $this->line(sprintf('%-28s CPM %5s → %-5s  CPC %5s → %s', $p->channel.' · '.$m->name, $p->cpm ?? '—', $r['cpm'] ?? '=', $p->cpc ?? '—', $r['cpc'] ?? '='));
        }
        if (! $this->option('uitvoeren')) {
            $this->warn('Alleen getoond. Bewaar met --uitvoeren.');

            return self::SUCCESS;
        }
        DB::transaction(function () use ($todo, $plan, $data) {
            foreach ($todo as [$m, $p, $r]) {
                $old = 'CPM '.($p->cpm ?? '—').', CPC '.($p->cpc ?? '—');
                $p->update(array_filter(['cpm' => $r['cpm'] ?? null, 'cpc' => $r['cpc'] ?? null], fn ($v) => $v !== null));
                Activity::record('kanaal gewijzigd', $plan, details: $p->channel.' ('.$m->name.'): '.$old.' → CPM '.($p->cpm ?? '—').', CPC '.($p->cpc ?? '—').'. '.($data['reason'] ?? ''));
            }
        });
        $this->info('Bewaard: '.count($todo).' kanalen.');

        return self::SUCCESS;
    }
}
