<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

/** Eén dagelijkse taak voor Plesk: reservekopie + zelftest. Zwijgt als alles in orde is. */
class Daily extends Command
{
    protected $signature = 'atlas:dagelijks';

    protected $description = 'Dagelijkse reservekopie en controle (meldt alleen problemen)';

    public function handle(): int
    {
        $ok = true;
        try {
            $this->callSilently('atlas:backup');
        } catch (\Throwable $e) {
            fwrite(STDERR, 'Atlas: reservekopie mislukt: '.$e->getMessage()."\n");
            $ok = false;
        }
        if ($this->call('atlas:selftest', ['--stil' => true]) !== self::SUCCESS) {
            $ok = false;
        }

        return $ok ? self::SUCCESS : self::FAILURE;
    }
}
