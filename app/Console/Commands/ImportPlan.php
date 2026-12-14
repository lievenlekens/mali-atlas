<?php

namespace App\Console\Commands;

use App\Models\Activity;
use App\Models\Client;
use App\Models\Plan;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Maakt een campagneplan met markten en kanalen uit een nagekeken JSON-bestand (bv. een voorstel).
 * Een bestaand leeg plan (zonder markten) kan worden hergebruikt. Een plan met markten wordt nooit overschreven.
 * Zonder --uitvoeren toont het alleen wat er zou gebeuren.
 */
class ImportPlan extends Command
{
    protected $signature = 'atlas:plan-import {bestand : Pad tegenover de projectmap} {--vervang : Een bestaand plan met dezelfde naam en hetzelfde jaar opnieuw opbouwen (markten, kanalen en resultaten worden vervangen)} {--uitvoeren : Echt bewaren (anders alleen tonen)}';

    protected $description = 'Campagneplan met periode, markten en kanalen uit een bestand aanmaken';

    public function handle(): int
    {
        $path = base_path($this->argument('bestand'));
        $d = is_file($path) ? json_decode(file_get_contents($path), true) : null;
        if (! is_array($d) || empty($d['plan']) || empty($d['markets'])) {
            $this->error('Bestand niet gevonden of onleesbaar. Niets gewijzigd.');

            return self::FAILURE;
        }
        $client = Client::where('name', $d['client'])->first();
        if (! $client) {
            $this->error('Klant niet gevonden: '.$d['client'].'. Niets gewijzigd.');

            return self::FAILURE;
        }
        $p = $d['plan'];
        $n = (int) $p['month_count'];
        if (abs(array_sum(array_column($d['markets'], 'share_pct')) - 100) > 0.01) {
            $this->error('Markten komen niet uit op 100%. Niets gewijzigd.');

            return self::FAILURE;
        }
        foreach ($d['markets'] as $m) {
            if (abs(array_sum(array_column($m['placements'], 'share_pct')) - 100) > 0.01) {
                $this->error('Kanalen in '.$m['name'].' komen niet uit op 100%. Niets gewijzigd.');

                return self::FAILURE;
            }
        }
        if (isset($p['season']) && (count($p['season']) !== $n || abs(array_sum($p['season']) - 100) > 0.01)) {
            $this->error('Seizoen moet '.$n.' waarden hebben die samen 100 zijn. Niets gewijzigd.');

            return self::FAILURE;
        }
        $existing = Plan::where('client_id', $client->id)->where('name', $p['name'])->where('year', $p['year'])->first();
        if ($existing && $this->option('vervang')) {
            $this->warn('Plan '.$existing->id.' wordt opnieuw opgebouwd: '.$existing->markets()->count().' markten, '.$existing->results()->count().' resultaten gaan weg (eerst een reservekopie).');
            $d['reuse'] = ['name' => $existing->name, 'year' => $existing->year, 'replace' => true];
        } elseif ($existing) {
            $this->error('Er bestaat al een plan "'.$p['name'].'" '.$p['year'].' bij '.$client->name.'. Niets gewijzigd.');

            return self::FAILURE;
        }
        $reuse = null;
        if (! empty($d['reuse'])) {
            $reuse = Plan::where('client_id', $client->id)->where('name', $d['reuse']['name'])->where('year', $d['reuse']['year'])->first();
            if ($reuse && $reuse->markets()->exists() && empty($d['reuse']['replace'])) {
                $this->warn('Plan "'.$reuse->name.'" '.$reuse->year.' heeft al markten; er komt een nieuw plan bij.');
                $reuse = null;
            }
        }

        $this->line(($reuse ? 'Hergebruik leeg plan '.$reuse->id.' ("'.$reuse->name.' '.$reuse->year.'") als ' : 'Nieuw plan ').'"'.$p['name'].'" bij '.$client->name);
        $this->line('Periode: '.$n.' maanden vanaf '.Plan::MONTHS[$p['start_month'] - 1].' '.$p['year'].' · budget € '.number_format($p['total_budget'], 0, ',', '.').' · status '.$p['status']);
        foreach ($d['markets'] as $m) {
            $this->line('  '.$m['name'].' '.$m['share_pct'].'%');
            foreach ($m['placements'] as $pl) {
                $this->line(sprintf('    %-34s %6s%%  CPM %6s  CPC %5s  fee %s', $pl['channel'].(isset($pl['subgroup']) ? ' · '.$pl['subgroup'] : ''), $pl['share_pct'], $pl['cpm'] ?? '—', $pl['cpc'] ?? '—', $pl['management_fee'] ?? 0));
            }
        }
        if (! $this->option('uitvoeren')) {
            $this->warn('Alleen getoond. Bewaar met --uitvoeren.');

            return self::SUCCESS;
        }
        if ($reuse && ! empty($d['reuse']['replace'])) {
            $this->call('atlas:backup');
        }
        $plan = DB::transaction(function () use ($d, $p, $client, $reuse) {
            if ($reuse && ! empty($d['reuse']['replace'])) {
                $reuse->results()->delete();
                foreach ($reuse->markets as $old) {
                    $old->placements()->delete();
                    $old->delete();
                }
                Activity::record('plan opnieuw opgebouwd', $reuse, details: $d['source'] ?? null);
            }
            $fields = collect($p)->only(['name', 'year', 'start_month', 'month_count', 'total_budget', 'status', 'season', 'objectives', 'commission_partner', 'commission_pct', 'invoice_mode', 'internal_notes', 'share_budget', 'share_commission'])->all();
            $plan = $reuse ?: new Plan(['client_id' => $client->id]);
            $plan->client_id = $client->id;
            $plan->fill($fields)->save();
            if (empty($p['season'])) {
                $plan->update(['season' => $plan->defaultSeason()]);
            }
            foreach ($d['markets'] as $mi => $m) {
                $market = $plan->markets()->create(['name' => $m['name'], 'share_pct' => $m['share_pct'], 'position' => $mi]);
                foreach ($m['placements'] as $pi => $pl) {
                    $market->placements()->create([
                        'channel' => $pl['channel'], 'subgroup' => $pl['subgroup'] ?? null, 'share_pct' => $pl['share_pct'], 'cpm' => $pl['cpm'] ?? null, 'cpc' => $pl['cpc'] ?? null,
                        'management_fee' => $pl['management_fee'] ?? 0, 'active_months' => $pl['active_months'] ?? null, 'season' => $pl['season'] ?? null, 'position' => $pi,
                    ]);
                }
            }
            Activity::record('plan aangemaakt', $plan, details: $d['source'] ?? null);

            return $plan;
        });
        $this->info('Bewaard: plan '.$plan->id.' "'.$plan->name.'" ('.$plan->period().').');

        return self::SUCCESS;
    }
}
