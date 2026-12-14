<?php

namespace App\Console\Commands;

use App\Models\Activity;
use App\Models\Plan;
use Illuminate\Console\Command;

/**
 * Zet de geplande CPM of CPC van een kanaal in alle markten van een plan. Zonder --uitvoeren toont het alleen wat er zou gebeuren.
 */
class SetRate extends Command
{
    protected $signature = 'atlas:kanaal-tarief {plan} {jaar} {kanaal} {soort : cpm of cpc} {waarde} {--uitvoeren : Echt bewaren (anders alleen tonen)}';

    protected $description = 'Geplande CPM of CPC van een kanaal aanpassen in alle markten van een plan';

    public function handle(): int
    {
        $kind = strtolower($this->argument('soort'));
        $value = (float) str_replace(',', '.', $this->argument('waarde'));
        if (! in_array($kind, ['cpm', 'cpc'], true) || $value <= 0) {
            $this->error('Soort moet cpm of cpc zijn en de waarde groter dan 0. Niets gewijzigd.');

            return self::FAILURE;
        }
        $plans = Plan::where('name', $this->argument('plan'))->where('year', (int) $this->argument('jaar'))->get();
        if ($plans->count() !== 1) {
            $this->error('Verwacht precies één plan, gevonden: '.$plans->count().'. Niets gewijzigd.');

            return self::FAILURE;
        }
        $plan = $plans->first();
        $hits = $plan->markets()->with('placements')->get()->flatMap(fn ($m) => $m->placements->filter(fn ($p) => mb_strtolower($p->channel) === mb_strtolower($this->argument('kanaal')))->map(fn ($p) => [$m, $p]));
        if ($hits->isEmpty()) {
            $this->error('Kanaal niet gevonden in dit plan. Niets gewijzigd.');

            return self::FAILURE;
        }
        foreach ($hits as [$m, $p]) {
            $this->line($p->channel.' · '.$m->name.': '.strtoupper($kind).' '.($p->$kind ?: '—').' → '.$value);
            if ($this->option('uitvoeren')) {
                $old = $p->$kind;
                $p->update([$kind => $value]);
                Activity::record('kanaal gewijzigd', $plan, details: $p->channel.' ('.$m->name.'): '.strtoupper($kind).' '.($old ?: '—').' → '.$value.' (afgestemd op de maandrapporten)');
            }
        }
        $this->info($this->option('uitvoeren') ? 'Bewaard.' : 'Alleen getoond. Bewaar met --uitvoeren.');

        return self::SUCCESS;
    }
}
