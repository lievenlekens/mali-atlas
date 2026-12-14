<?php

namespace App\Console\Commands;

use App\Models\Activity;
use App\Models\Client;
use App\Models\Plan;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Zet het plan "Malta Benelux 2026" onder de klant Glenaki en verwijdert het bestaande plan van Glenaki.
 * Zonder --uitvoeren toont het alleen wat er zou gebeuren. Maakt eerst een reservekopie.
 */
class MoveMalta extends Command
{
    protected $signature = 'atlas:malta-naar-glenaki {--uitvoeren : Echt uitvoeren (anders alleen tonen)}';

    protected $description = 'Malta-plan onder Glenaki zetten en het oude Glenaki-plan verwijderen';

    public function handle(): int
    {
        $glenaki = Client::where('name', 'like', '%glenaki%')->get();
        if ($glenaki->count() !== 1) {
            $this->error('Verwacht precies één klant met "Glenaki" in de naam, gevonden: '.$glenaki->count().'. Niets gewijzigd.');

            return self::FAILURE;
        }
        $glenaki = $glenaki->first();
        $malta = Plan::with('client')->where('name', 'Malta Benelux 2026')->get();
        if ($malta->count() !== 1) {
            $this->error('Verwacht precies één plan "Malta Benelux 2026", gevonden: '.$malta->count().'. Niets gewijzigd.');

            return self::FAILURE;
        }
        $malta = $malta->first();
        $old = Plan::where('client_id', $glenaki->id)->where('id', '!=', $malta->id)->get();
        if ($old->count() > 1) {
            $this->error('Glenaki heeft '.$old->count().' plannen; ik weet niet welk weg moet. Niets gewijzigd:');
            foreach ($old as $p) {
                $this->line("  plan {$p->id}: {$p->name} ({$p->year})");
            }

            return self::FAILURE;
        }

        $this->line("Klant: {$glenaki->name} (klant {$glenaki->id})");
        foreach ($old as $p) {
            $this->line("Verwijderen: plan {$p->id} \"{$p->name}\" ({$p->year}, € ".number_format((float) $p->total_budget, 0, ',', '.').', '.$p->markets()->count().' markten)');
        }
        $this->line("Verplaatsen: plan {$malta->id} \"{$malta->name}\" van {$malta->client->name} naar {$glenaki->name}");

        if (! $this->option('uitvoeren')) {
            $this->warn('Alleen getoond. Draai opnieuw met --uitvoeren om het echt te doen.');

            return self::SUCCESS;
        }

        $this->call('atlas:backup');
        $from = $malta->client;
        DB::transaction(function () use ($old, $malta, $glenaki) {
            foreach ($old as $p) {
                Activity::record('plan verwijderd (vervangen door Malta Benelux 2026)', null, $glenaki, $p->name.' ('.$p->year.')');
                $p->delete();
            }
            $malta->forceFill(['client_id' => $glenaki->id])->save();
            Activity::record('plan verplaatst naar '.$glenaki->name, $malta->refresh());
        });
        $this->info('Klaar. "'.$malta->name.'" staat nu onder '.$glenaki->name.'.');
        $left = $from->plans()->count();
        $this->line("Klant {$from->name} heeft nog {$left} plan(nen) en ".$from->users()->count().' gebruiker(s).');

        return self::SUCCESS;
    }
}
