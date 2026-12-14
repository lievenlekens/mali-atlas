<?php

namespace App\Console\Commands;

use App\Models\Client;
use Illuminate\Console\Command;

/** Overzicht van klanten en plannen (alleen lezen), handig om vanuit Plesk te kijken wat er in Atlas staat. */
class Overview extends Command
{
    protected $signature = 'atlas:overzicht';

    protected $description = 'Toon klanten en plannen (alleen lezen)';

    public function handle(): int
    {
        foreach (Client::with('plans.markets.placements', 'users')->orderBy('id')->get() as $c) {
            $this->line("KLANT {$c->id}: {$c->name} ({$c->language}) · {$c->users->count()} gebruiker(s)");
            foreach ($c->plans as $p) {
                $this->line("  PLAN {$p->id}: {$p->name} · {$p->year} · € ".number_format((float) $p->total_budget, 0, ',', '.')
                    ." · {$p->status} · ".($p->shared_at ? 'gedeeld' : 'niet gedeeld')
                    .' · markten: '.$p->markets->map(fn ($m) => $m->name.' '.(float) $m->share_pct.'% ('.$m->placements->count().' kanalen)')->join(', ')
                    .' · aangemaakt '.$p->created_at?->format('d-m H:i'));
            }
        }

        return self::SUCCESS;
    }
}
