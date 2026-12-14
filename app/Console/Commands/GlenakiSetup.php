<?php

namespace App\Console\Commands;

use App\Models\Activity;
use App\Models\Client;
use App\Models\Plan;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Eenmalige opruiming bij Glenaki: lege klant Visit Malta weg, plannen per jaar,
 * een leeg Malta-plan voor 2027 en een leeg Seabourn-plan voor 2027.
 * Zonder --uitvoeren toont het alleen wat er zou gebeuren. Twee keer draaien is veilig.
 */
class GlenakiSetup extends Command
{
    protected $signature = 'atlas:glenaki-opzet {--uitvoeren : Echt uitvoeren (anders alleen tonen)}';

    protected $description = 'Glenaki: lege klant Visit Malta verwijderen, Malta 2027 en Seabourn 2027 aanmaken';

    public function handle(): int
    {
        $glenaki = Client::where('name', 'like', '%glenaki%')->get();
        if ($glenaki->count() !== 1) {
            $this->error('Verwacht precies één klant Glenaki, gevonden: '.$glenaki->count().'. Niets gewijzigd.');

            return self::FAILURE;
        }
        $glenaki = $glenaki->first();
        $steps = [];

        $vm = Client::withCount(['plans', 'users'])->where('name', 'Visit Malta')->get();
        foreach ($vm as $c) {
            if ($c->plans_count === 0 && $c->users_count === 0) {
                $steps[] = ['Klant "Visit Malta" (klant '.$c->id.') verwijderen: geen plannen, geen gebruikers', fn () => $this->deleteClient($c)];
            } else {
                $this->warn('Klant "Visit Malta" (klant '.$c->id.') heeft nog '.$c->plans_count.' plan(nen) en '.$c->users_count.' gebruiker(s); blijft staan.');
            }
        }

        $malta2026 = Plan::where('client_id', $glenaki->id)->where('name', 'Malta Benelux 2026')->first();
        if ($malta2026) {
            $steps[] = ['Plan "Malta Benelux 2026" hernoemen naar "Malta Benelux" (jaar blijft 2026)', fn () => $malta2026->forceFill(['name' => 'Malta Benelux'])->save()];
        }
        foreach ([['Malta Benelux', 2027], ['Seabourn', 2027]] as [$name, $year]) {
            if (! Plan::where('client_id', $glenaki->id)->where('name', $name)->where('year', $year)->exists()) {
                $steps[] = ["Leeg plan \"$name\" voor $year aanmaken (concept, niet gedeeld)", fn () => $this->emptyPlan($glenaki, $name, $year)];
            }
        }

        if (! $steps) {
            $this->info('Alles staat al goed; niets gewijzigd.');

            return self::SUCCESS;
        }
        foreach ($steps as [$label]) {
            $this->line('- '.$label);
        }
        if (! $this->option('uitvoeren')) {
            $this->warn('Alleen getoond. Draai opnieuw met --uitvoeren om het echt te doen.');

            return self::SUCCESS;
        }
        $this->call('atlas:backup');
        DB::transaction(function () use ($steps) {
            foreach ($steps as [, $do]) {
                $do();
            }
        });
        $this->info('Klaar.');

        return self::SUCCESS;
    }

    private function deleteClient(Client $c): void
    {
        Activity::record('klant verwijderd', details: $c->name.' (klant '.$c->id.', leeg)');
        $c->delete();
    }

    private function emptyPlan(Client $client, string $name, int $year): void
    {
        $plan = (new Plan)->forceFill([
            'client_id' => $client->id, 'name' => $name, 'year' => $year, 'total_budget' => 0,
            'status' => 'concept', 'season' => Plan::DEFAULT_SEASON, 'invoice_mode' => 'gelijk', 'share_budget' => true,
        ]);
        $plan->save();
        Activity::record('plan aangemaakt (leeg)', $plan);
    }
}
