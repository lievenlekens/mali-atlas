<?php

namespace App\Services;

use App\Models\Plan;
use App\Support\Format;

/**
 * Rekent een plan door zoals Mali Media werkt:
 * totaalbudget → markt (%) → kanaal (%) → maand (seizoens-%).
 * Per kanaal: managementvergoeding per maand eraf = mediakost; CPM en CPC geven verwachte views en kliks.
 */
class BudgetCalculator
{
    public function __construct(private Plan $plan) {}

    public static function for(Plan $plan): self
    {
        $plan->loadMissing('markets.placements');

        return new self($plan);
    }

    public function season(): array
    {
        $s = array_values(array_map('floatval', $this->plan->season ?: Plan::DEFAULT_SEASON));

        return array_pad(array_slice($s, 0, 12), 12, 0.0);
    }

    /** Alle rijen met bedragen per maand. */
    public function rows(): array
    {
        $total = (float) $this->plan->total_budget;
        $season = $this->season();
        $rows = [];
        foreach ($this->plan->markets as $market) {
            $marketBudget = $total * (float) $market->share_pct / 100;
            foreach ($market->placements as $p) {
                $yearly = $marketBudget * (float) $p->share_pct / 100;
                $months = array_map(fn ($pct) => round($yearly * $pct / 100, 2), $season);
                $fee = (float) $p->management_fee;
                $media = array_map(fn ($m) => round(max(0, $m - $fee), 2), $months);
                $mediaTotal = array_sum($media);
                $rows[] = [
                    'market' => $market,
                    'placement' => $p,
                    'yearly' => round($yearly, 2),
                    'months' => $months,
                    'fee_total' => round($fee * 12, 2),
                    'media' => $media,
                    'media_total' => round($mediaTotal, 2),
                    'impressions' => $p->cpm > 0 ? (int) round($mediaTotal / (float) $p->cpm * 1000) : null,
                    'clicks' => $p->cpc > 0 ? (int) round($mediaTotal / (float) $p->cpc) : null,
                    'months_impressions' => $p->cpm > 0 ? array_map(fn ($m) => (int) round($m / (float) $p->cpm * 1000), $media) : null,
                ];
            }
        }

        return $rows;
    }

    public function monthTotals(): array
    {
        $t = array_fill(0, 12, 0.0);
        foreach ($this->rows() as $r) {
            foreach ($r['months'] as $i => $v) {
                $t[$i] += $v;
            }
        }

        return array_map(fn ($v) => round($v, 2), $t);
    }

    /** Interne cijfers: totale vergoeding, mediakost, commissie, facturatie per maand. */
    public function internal(): array
    {
        $rows = $this->rows();
        $fees = array_sum(array_column($rows, 'fee_total'));
        $media = array_sum(array_column($rows, 'media_total'));
        $commission = round($media * (float) $this->plan->commission_pct / 100, 2);
        $invoice = $this->plan->invoice_mode === 'gelijk'
            ? array_fill(0, 12, round((float) $this->plan->total_budget / 12, 2))
            : $this->monthTotals();

        return ['fees' => round($fees, 2), 'media' => round($media, 2), 'commission' => $commission, 'invoice' => $invoice];
    }

    /**
     * Controles die fouten zoals in oude sheets meteen tonen:
     * percentages die niet op 100 uitkomen, vergoedingen hoger dan het maandbudget.
     */
    public function warnings(): array
    {
        $w = [];
        $seasonSum = array_sum($this->season());
        if (abs($seasonSum - 100) > 0.01) {
            $w[] = 'De seizoensverdeling telt op tot '.Format::pct($seasonSum).' in plaats van 100%.';
        }
        $markets = $this->plan->markets;
        if ($markets->isNotEmpty()) {
            $sum = $markets->sum(fn ($m) => (float) $m->share_pct);
            if (abs($sum - 100) > 0.01) {
                $w[] = 'De markten tellen op tot '.Format::pct($sum).' in plaats van 100%.';
            }
        }
        foreach ($markets as $m) {
            if ($m->placements->isEmpty()) {
                continue;
            }
            $sum = $m->placements->sum(fn ($p) => (float) $p->share_pct);
            if (abs($sum - 100) > 0.01) {
                $w[] = "De kanalen in {$m->name} tellen op tot ".Format::pct($sum).' in plaats van 100%.';
            }
        }
        foreach ($this->rows() as $r) {
            $min = min($r['months']);
            if ($r['placement']->management_fee > 0 && $min < (float) $r['placement']->management_fee) {
                $w[] = "Bij {$r['market']->name} · {$r['placement']->channel} is de managementvergoeding in sommige maanden hoger dan het maandbudget.";
            }
        }

        return $w;
    }
}
