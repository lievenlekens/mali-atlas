<?php

namespace App\Console\Commands;

use App\Models\Activity;
use App\Models\Plan;
use Illuminate\Console\Command;

/** Zet de doelstellingen van een plan uit een nagekeken tekstbestand. */
class PlanText extends Command
{
    protected $signature = 'atlas:plan-doelstellingen {plan : Id van het plan} {bestand : Pad tegenover de projectmap}';

    protected $description = 'Doelstellingen van een plan uit een tekstbestand zetten';

    public function handle(): int
    {
        $plan = Plan::find((int) $this->argument('plan'));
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
