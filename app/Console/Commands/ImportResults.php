<?php

namespace App\Console\Commands;

use App\Models\Activity;
use App\Models\Plan;
use App\Models\Result;
use App\Models\User;
use App\Services\BudgetCalculator;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Zet nagekeken maandcijfers (views, kliks, bereik, CPM en CPC; nooit budget of kosten) uit een JSON-bestand als bevestigde resultaten op een plan.
 * Het bestand is door het team uit de maandrapporten gehaald en nagekeken. Zonder --uitvoeren toont het alleen wat er zou gebeuren.
 * Bestaande resultaten worden niet overschreven, tenzij met --overschrijven.
 */
class ImportResults extends Command
{
    protected $signature = 'atlas:resultaten-import {bestand : Pad tegenover de projectmap, bv. database/data/malta-2026-rapporten-jan-apr.json}
        {--door= : E-mailadres van wie bevestigt (standaard de eerste beheerder)}
        {--uitvoeren : Echt bewaren (anders alleen tonen)}
        {--overschrijven : Bestaande resultaten van die maanden vervangen}';

    protected $description = 'Nagekeken maandcijfers uit een rapport als bevestigde resultaten op een plan zetten (zonder bedragen)';

    public function handle(): int
    {
        $path = base_path($this->argument('bestand'));
        $data = is_file($path) ? json_decode(file_get_contents($path), true) : null;
        if (! is_array($data) || empty($data['months'])) {
            $this->error('Bestand niet gevonden of onleesbaar. Niets gewijzigd.');

            return self::FAILURE;
        }
        $plans = Plan::where('name', $data['plan'])->where('year', (int) $data['year'])->get();
        if ($plans->count() !== 1) {
            $this->error('Verwacht precies één plan "'.$data['plan'].' '.$data['year'].'", gevonden: '.$plans->count().'. Niets gewijzigd.');

            return self::FAILURE;
        }
        $plan = $plans->first();
        $placements = $plan->markets()->with('placements')->get()->flatMap(fn ($m) => $m->placements->map(fn ($p) => [$m->name, $p]));
        $find = function (string $market, string $channel) use ($placements) {
            $hit = $placements->first(fn ($x) => mb_strtolower($x[0]) === mb_strtolower($market) && (mb_strtolower($x[1]->label()) === mb_strtolower($channel) || (! $x[1]->subgroup && mb_strtolower($x[1]->channel) === mb_strtolower($channel))));

            return $hit ? $hit[1] : null;
        };

        $calc = new BudgetCalculator($plan);
        $rows = collect($calc->rows())->keyBy(fn ($r) => $r['placement']->id);
        $sum = [];
        $w = [];
        $missing = [];
        foreach ($data['months'] as $month => $lines) {
            foreach ($lines as $l) {
                $p = $find($l['market'], $l['channel']);
                if (! $p) {
                    $missing[] = $l['market'].' · '.$l['channel'].' ('.$l['campaign'].')';

                    continue;
                }
                foreach (['impressions', 'clicks', 'reach'] as $f) {
                    if (isset($l[$f]) && $l[$f] !== null) {
                        $sum[(int) $month][$p->id][$f] = ($sum[(int) $month][$p->id][$f] ?? 0) + (int) $l[$f];
                    }
                }
                // CPM gewogen op views, CPC gewogen op kliks, zodat het gemiddelde over de campagnes klopt.
                if (! empty($l['cpm']) && ! empty($l['impressions'])) {
                    $w[(int) $month][$p->id]['cpm'][] = [(float) $l['cpm'], (int) $l['impressions']];
                }
                if (! empty($l['cpc']) && ! empty($l['clicks'])) {
                    $w[(int) $month][$p->id]['cpc'][] = [(float) $l['cpc'], (int) $l['clicks']];
                }
            }
        }
        foreach ($w as $month => $byP) {
            foreach ($byP as $pid => $kinds) {
                foreach ($kinds as $k => $pairs) {
                    $tw = array_sum(array_column($pairs, 1));
                    $sum[$month][$pid][$k] = $tw > 0 ? round(array_sum(array_map(fn ($x) => $x[0] * $x[1], $pairs)) / $tw, 3) : null;
                }
            }
        }
        if ($missing) {
            $this->error('Geen kanaal in het plan voor: '.implode(', ', array_unique($missing)).'. Niets gewijzigd.');

            return self::FAILURE;
        }

        $existing = Result::where('plan_id', $plan->id)->whereIn('month', array_keys($sum))->count();
        $this->line($plan->name.' '.$plan->year.' · bron: '.($data['source'] ?? $this->argument('bestand')));
        foreach ($sum as $month => $byP) {
            $this->line('');
            $this->line($plan->monthName($month));
            foreach ($byP as $pid => $v) {
                $r = $rows[$pid] ?? null;
                $exp = $r ? BudgetCalculator::expectedByMonth($r)[$month] : null;
                $p = $r['placement'] ?? null;
                $this->line(sprintf('  %-28s views %11s%s  kliks %8s%s  bereik %10s  cpm %6s  cpc %6s',
                    ($p ? $p->label().' · '.$p->market->name : $pid),
                    number_format($v['impressions'] ?? 0, 0, ',', '.'),
                    $exp && $exp['views'] ? ' (verwacht '.number_format($exp['views'], 0, ',', '.').')' : '',
                    isset($v['clicks']) ? number_format($v['clicks'], 0, ',', '.') : '—',
                    $exp && $exp['clicks'] ? ' (verwacht '.number_format($exp['clicks'], 0, ',', '.').')' : '',
                    isset($v['reach']) ? number_format($v['reach'], 0, ',', '.') : '—',
                    isset($v['cpm']) ? number_format($v['cpm'], 2, ',', '.') : '—',
                    isset($v['cpc']) ? number_format($v['cpc'], 2, ',', '.') : '—'));
            }
        }
        $this->line('');
        if ($existing && ! $this->option('overschrijven')) {
            $this->warn('Er staan al '.$existing.' resultaten in deze maanden. Niets gewijzigd. Gebruik --overschrijven om ze te vervangen.');

            return $this->option('uitvoeren') ? self::FAILURE : self::SUCCESS;
        }
        if (! $this->option('uitvoeren')) {
            $this->warn('Alleen getoond. Bewaar met --uitvoeren.');

            return self::SUCCESS;
        }

        $by = $this->option('door') ? User::where('email', $this->option('door'))->first() : User::where('role', 'beheerder')->orderBy('id')->first();
        $this->call('atlas:backup');
        DB::transaction(function () use ($sum, $plan, $by, $data) {
            foreach ($sum as $month => $byP) {
                foreach ($byP as $pid => $v) {
                    Result::updateOrCreate(['placement_id' => $pid, 'month' => $month], [
                        'plan_id' => $plan->id,
                        'impressions' => $v['impressions'] ?? null,
                        'clicks' => $v['clicks'] ?? null,
                        'reach' => $v['reach'] ?? null,
                        'cpm' => $v['cpm'] ?? null,
                        'cpc' => $v['cpc'] ?? null,
                        'spend' => null,
                        'confirmed_by' => $by?->id,
                    ]);
                }
                Activity::record('resultaten bevestigd', $plan, details: $plan->monthName($month).': '.count($byP).' kanaal/kanalen uit '.($data['source'] ?? 'rapport').', zonder bedragen');
            }
        });
        $this->info('Bewaard: '.array_sum(array_map('count', $sum)).' resultaten in '.count($sum).' maand(en).');

        return self::SUCCESS;
    }
}
