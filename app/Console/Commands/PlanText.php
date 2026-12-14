<?php

namespace App\Console\Commands;

use App\Models\Activity;
use App\Models\Plan;
use Illuminate\Console\Command;

/** Zet de doelstellingen van een plan uit een nagekeken tekstbestand. */
class PlanText extends Command
{
    protected $signature = 'atlas:plan-doelstellingen {plan : Id van het plan, of naam en jaar als "Malta Benelux:2026"} {bestand : Pad tegenover de projectmap}';

    protected $description = 'Doelstellingen van een plan uit een tekstbestand zetten';

    public function handle(): int
    {
        $arg = (string) $this->argument('plan');
        $plan = ctype_digit($arg) ? Plan::find((int) $arg)
            : (str_contains($arg, ':') ? Plan::where('name', strstr($arg, ':', true))->where('year', (int) substr(strrchr($arg, ':'), 1))->get() : collect());
        if ($plan instanceof \Illuminate\Support\Collection) {
            $plan = $plan->count() === 1 ? $plan->first() : null;
        }
        $path = base_path($this->argument('bestand'));
        if (! $plan || ! is_file($path)) {
            $this->error('Plan of bestand niet gevonden. Niets gewijzigd.');

            return self::FAILURE;
        }
        $plan->update(['objectives' => trim(file_get_contents($path))]);
        Activity::record('plan gewijzigd', $plan, details: 'doelstellingen herschreven');
        $this->info('Doelstellingen bewaard voor "'.$plan->name.'".');

        return self::SUCCESS;
    }
}
