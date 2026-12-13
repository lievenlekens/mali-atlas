<?php

namespace App\Console\Commands;

use App\Models\Activity;
use App\Models\Client;
use App\Models\Market;
use App\Models\Placement;
use App\Models\Plan;
use App\Services\BudgetCalculator;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Zet het Malta-plan 2026 (BudgetSplit2026.xlsx) in Atlas. Wordt niet gedeeld met de klant.
 * Doet niets als het plan al bestaat, dus twee keer draaien is veilig.
 */
class ImportMalta extends Command
{
    protected $signature = 'atlas:import-malta';

    protected $description = 'Zet het Malta Benelux-plan 2026 uit BudgetSplit2026.xlsx in Atlas (niet gedeeld)';

    private const NAME = 'Malta Benelux 2026';

    public function handle(): int
    {
        $client = Client::whereRaw('LOWER(name) IN (?, ?)', ['visit malta', 'malta'])->first();
        if ($client && Plan::where('client_id', $client->id)->where('name', self::NAME)->exists()) {
            $this->info('Het plan "'.self::NAME.'" bestaat al; niets gewijzigd.');

            return self::SUCCESS;
        }

        DB::transaction(function () use (&$client, &$plan) {
            if (! $client) {
                $client = (new Client)->forceFill(['name' => 'Visit Malta', 'language' => 'en']);
                $client->save();
            }

            $plan = (new Plan)->forceFill([
                'client_id' => $client->id,
                'name' => self::NAME,
                'year' => 2026,
                'total_budget' => 144000,
                'status' => 'concept',
                'season' => [5, 8, 8, 9, 9, 9, 9, 9, 9, 9, 8, 8],
                'objectives' => null,
                'commission_partner' => 'Glenaki',
                'commission_pct' => 10,
                'invoice_mode' => 'gelijk',
                'internal_notes' => "Overgenomen uit BudgetSplit2026.xlsx.\n- Management fee van € 150 per kanaal per maand, alleen in België (zoals in het Excelblad).\n- Facturatie gelijk per maand: € 12.000.\n- In het Excelblad toonde het GEO-tabblad de cijfers van TikTok; hier staat GEO op 10% van België (€ 12.240), zoals op het Budget-tabblad.",
                'share_budget' => true,
            ]);
            $plan->save();

            // [kanaal, aandeel %, CPM, CPC, management fee per maand]
            $markets = [
                ['België', 85, [
                    ['Instagram video', 14, 3, null, 150],
                    ['Facebook', 18, 2.7, 0.33, 150],
                    ['Facebook video', 17, 4, null, 150],
                    ['Google Ads', 28, 2.5, 0.19, 150],
                    ['GEO-content', 10, null, null, 150],
                    ['TikTok', 13, 3, null, 150],
                ]],
                ['Luxemburg', 15, [
                    ['Instagram video', 20, 3, null, 0],
                    ['Facebook', 24, 2.7, 0.33, 0],
                    ['Facebook video', 22, 4, null, 0],
                    ['Google Ads', 34, 2.5, 0.19, 0],
                ]],
            ];
            foreach ($markets as $mi => [$name, $pct, $channels]) {
                $market = (new Market)->forceFill(['plan_id' => $plan->id, 'name' => $name, 'share_pct' => $pct, 'position' => $mi]);
                $market->save();
                foreach ($channels as $ci => [$channel, $share, $cpm, $cpc, $fee]) {
                    (new Placement)->forceFill([
                        'market_id' => $market->id, 'channel' => $channel, 'share_pct' => $share,
                        'cpm' => $cpm, 'cpc' => $cpc, 'management_fee' => $fee,
                        'visible_to_partners' => false, 'position' => $ci,
                    ])->save();
                }
            }
            Activity::record('plan aangemaakt uit BudgetSplit2026.xlsx', $plan);
        });

        $plan->load('markets.placements');
        $calc = BudgetCalculator::for($plan);
        $in = $calc->internal();
        $this->info('Plan "'.self::NAME.'" aangemaakt bij '.$client->name.' (plan '.$plan->id.', niet gedeeld).');
        $this->line('Mediakost '.number_format($in['media'], 2, ',', '.').' · management fees '.number_format($in['fees'], 2, ',', '.').' · commissie '.number_format($in['commission'], 2, ',', '.'));
        foreach ($calc->warnings() as $w) {
            $this->warn('Controle: '.$w);
        }

        return self::SUCCESS;
    }
}
