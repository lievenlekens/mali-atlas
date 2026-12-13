<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Str;

/**
 * Zet .env klaar op de server (Plesk heeft geen SSH). Overschrijft nooit een bestaand .env.
 * Het databasewachtwoord blijft leeg: dat vult een mens zelf in via Plesk > Bestanden.
 */
class MakeEnv extends Command
{
    protected $signature = 'atlas:env {--database=atlas} {--username=atlas}';

    protected $description = 'Maakt .env aan op basis van .env.example (zonder databasewachtwoord)';

    public function handle(): int
    {
        $path = base_path('.env');
        if (file_exists($path)) {
            $this->warn('.env bestaat al; er is niets gewijzigd.');

            return self::SUCCESS;
        }
        $env = file_get_contents(base_path('.env.example'));
        $set = function (string $key, string $value) use (&$env) {
            $env = preg_replace('/^'.preg_quote($key, '/').'=.*$/m', $key.'='.$value, $env, 1, $count);
            if (! $count) {
                $env .= "\n{$key}={$value}";
            }
        };
        $set('APP_KEY', 'base64:'.base64_encode(random_bytes(32)));
        $set('DB_DATABASE', $this->option('database'));
        $set('DB_USERNAME', $this->option('username'));
        $set('DB_PASSWORD', '');
        file_put_contents($path, $env);
        @chmod($path, 0600);
        $this->info('.env aangemaakt. Vul nu DB_PASSWORD in via Plesk > Bestanden > atlas.malimedia.be/.env.');

        return self::SUCCESS;
    }
}
