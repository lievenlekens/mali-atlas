<?php

namespace App\Console\Commands;

use App\Http\Controllers\PasswordController;
use App\Models\Activity;
use App\Models\Client;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Maakt een externe gebruiker aan met toegang tot één klant en verstuurt de uitnodiging.
 * Niemand kent het wachtwoord: de gebruiker kiest het zelf via de uitnodiging.
 */
class AddUser extends Command
{
    protected $signature = 'atlas:gebruiker {email} {naam} {klant : Naam van de klant} {--rol=klant_beslisser : Toegang bij de klant} {--organisatie=} {--taal=nl}';

    protected $description = 'Externe gebruiker aanmaken, toegang geven tot een klant en uitnodigen';

    public function handle(): int
    {
        $email = mb_strtolower(trim($this->argument('email')));
        $client = Client::where('name', $this->argument('klant'))->first();
        if (! $client) {
            $this->error('Klant niet gevonden. Niets gewijzigd.');

            return self::FAILURE;
        }
        if (User::where('email', $email)->exists()) {
            $this->error('Er bestaat al een gebruiker met '.$email.'. Niets gewijzigd.');

            return self::FAILURE;
        }
        $user = User::create(['name' => $this->argument('naam'), 'email' => $email, 'role' => 'extern', 'organisation' => $this->option('organisatie') ?: $client->name,
            'language' => $this->option('taal'), 'password' => Hash::make(Str::random(40))]);
        $client->users()->syncWithoutDetaching([$user->id => ['access_role' => $this->option('rol')]]);
        Activity::record('gebruiker aangemaakt', details: $email.' (extern, '.$this->option('rol').' bij '.$client->name.')');
        $url = PasswordController::invite($user);
        Activity::record('uitnodiging verstuurd', details: $email);
        $this->info('Gebruiker '.$email.' aangemaakt met toegang tot '.$client->name.' als '.$this->option('rol').'.');
        if (in_array(config('mail.default'), ['log', 'array'], true)) {
            $this->line('Er is nog geen mail ingesteld. Uitnodigingslink (eenmalig, kies daar zelf een wachtwoord):');
            $this->line($url);
        } else {
            $this->line('Uitnodiging gemaild naar '.$email.'.');
        }

        return self::SUCCESS;
    }
}
