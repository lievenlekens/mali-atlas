<?php

namespace App\Console\Commands;

use App\Models\Activity;
use App\Models\Plan;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Haalt een kanaal uit een markt van een plan en verdeelt zijn aandeel naar verhouding over de andere kanalen van die markt.
 * Zonder --uitvoeren toont het alleen wat er zou gebeuren. Maakt eerst een reservekopie.
 */
class RemoveChannel extends Command
{
    protected $signature = 'atlas:kanaal-weg {plan : Naam van het plan} {jaar} {markt} {kanaal} {--met-resultaten : Ook de bevestigde resultaten van dit kanaal verwijderen} {--uitvoeren : Echt uitvoeren (anders alleen tonen)}';

    protected $description = 'Kanaal uit een markt halen en het aandeel herverdelen over de andere kanalen van die markt';

    public function handle(): int
    {
        $plans = Plan::where('name', $this->argument('plan'))->where('year', (int) $this->argument('jaar'))->get();
        if ($plans->count() !== 1) {
            $this->error('Verwacht precies één plan, gevonden: '.$plans->count().'. Niets gewijzigd.');

            return self::FAILURE;
        }
        $plan = $plans->first();
        $market = $plan->markets()->where('name', $this->argument('markt'))->first();
        if (! $market) {
            $this->error('Markt niet gevonden. Niets gewijzigd.');

            return self::FAILURE;
        }
        $all = $market->placements()->get();
        $gone = $all->filter(fn ($p) => mb_strtolower($p->channel) === mb_strtolower($this->argument('kanaal')));
        if ($gone->count() !== 1) {
            $this->error('Verwacht precies één kanaal "'.$this->argument('kanaal').'" in '.$market->name.', gevonden: '.$gone->count().'. Niets gewijzigd.');

            return self::FAILURE;
        }
        $gone = $gone->first();
        $rest = $all->reject(fn ($p) => $p->id === $gone->id)->values();
        if ($rest->isEmpty()) {
            $this->error('Er blijft geen kanaal over om het budget naar te verschuiven. Niets gewijzigd.');

            return self::FAILURE;
        }
        $results = $plan->results()->where('placement_id', $gone->id)->count();
        if ($results > 0 && ! $this->option('met-resultaten')) {
            $this->error('Er staan '.$results.' bevestigde resultaten op '.$gone->channel.'. Die zouden verloren gaan. Niets gewijzigd.');

            return self::FAILURE;
        }

        $restSum = (float) $rest->sum('share_pct');
        $target = $restSum + (float) $gone->share_pct;
        $new = [];
        foreach ($rest as $p) {
            $new[$p->id] = $restSum > 0 ? round($p->share_pct / $restSum * $target, 2) : round($target / $rest->count(), 2);
        }
        // Afrondingsverschil op het grootste kanaal, zodat de markt exact op hetzelfde totaal blijft.
        $diff = round($target - array_sum($new), 2);
        $big = $rest->sortByDesc('share_pct')->first()->id;
        $new[$big] = round($new[$big] + $diff, 2);

        $this->line($plan->name.' '.$plan->year.' · '.$market->name.': '.$gone->channel.' ('.$gone->share_pct.'%) eruit.');
        foreach ($rest as $p) {
            $this->line('  '.$p->channel.': '.$p->share_pct.'% → '.$new[$p->id].'%');
        }
        $this->line('  Totaal markt: '.array_sum($new).'%');
        if ($results > 0) {
            $this->warn('  Ook '.$results.' bevestigde resultaten van '.$gone->channel.' worden verwijderd (er wordt eerst een reservekopie gemaakt).');
        }

        if (! $this->option('uitvoeren')) {
            $this->warn('Alleen getoond. Voer uit met --uitvoeren.');

            return self::SUCCESS;
        }

        $this->call('atlas:backup');
        DB::transaction(function () use ($plan, $market, $gone, $rest, $new) {
            foreach ($rest as $p) {
                $old = $p->share_pct;
                $p->update(['share_pct' => $new[$p->id]]);
                Activity::record('kanaal gewijzigd', $plan, details: $p->channel.' ('.$market->name.'): '.$old.'% → '.$new[$p->id].'% (herverdeling na schrappen '.$gone->channel.')');
            }
            $removed = $plan->results()->where('placement_id', $gone->id)->delete();
            if ($removed) {
                Activity::record('resultaten verwijderd', $plan, details: $removed.' resultaten van '.$gone->channel.' ('.$market->name.') mee verwijderd met het kanaal');
            }
            Activity::record('kanaal verwijderd', $plan, details: $gone->channel.' ('.$market->name.'), '.$gone->share_pct.'% herverdeeld over de andere kanalen');
            $gone->delete();
        });
        $this->info('Klaar.');

        return self::SUCCESS;
    }
}
