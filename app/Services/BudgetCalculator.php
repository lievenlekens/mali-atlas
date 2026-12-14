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
        $n = $this->plan->monthCount();
        $own = is_array($this->plan->season) && count($this->plan->season) === $n ? $this->plan->season : null;
        $s = array_values(array_map('floatval', $own ?: $this->plan->defaultSeason()));

        return array_pad(array_slice($s, 0, $n), $n, 0.0);
    }

    /** Alle rijen met bedragen per maand. */
    /** Totalen voor de opvolging: gepland, geboekt, gefactureerd, gerealiseerd. */
    public function tracking(?array $rows = null): array
    {
        $rows ??= $this->rows();
        $t = ['planned' => 0.0, 'booked' => 0.0, 'invoiced' => 0.0, 'realised' => 0.0, 'has_realised' => false];
        foreach ($rows as $r) {
            $p = $r['placement'];
            $t['planned'] += $r['yearly'];
            $t['booked'] += (float) $p->booked_amount;
            $t['invoiced'] += (float) $p->invoiced_amount;
            $t['realised'] += (float) $p->realised_amount;
            $t['has_realised'] = $t['has_realised'] || $p->realised_amount !== null;
        }

        return $t;
    }

    /** Totaal per maand over alle rijen. */
    public static function monthTotalsOf(array $rows): array
    {
        $m = array_fill(0, count($rows[0]['months'] ?? []) ?: 12, 0.0);
        foreach ($rows as $r) {
            foreach ($r['months'] as $i => $v) {
                $m[$i] += $v;
            }
        }

        return $m;
    }

    public function rows(): array
    {
        $total = (float) $this->plan->total_budget;
        $planSeason = $this->season();
        $n = $this->plan->monthCount();
        $rows = [];
        foreach ($this->plan->markets as $market) {
            $marketBudget = $total * (float) $market->share_pct / 100;
            foreach ($market->placements as $p) {
                $market->setRelation('plan', $this->plan);
                $p->setRelation('market', $market);
                $yearly = $marketBudget * (float) $p->share_pct / 100;
                // Een kanaal kan een eigen seizoensverdeling hebben; anders geldt die van het plan.
                $season = is_array($p->season) && count($p->season) === $n && array_sum(array_map('floatval', $p->season)) > 0
                    ? array_map('floatval', array_values($p->season)) : $planSeason;
                // Alleen de maanden waarin het kanaal loopt; het seizoensgewicht wordt over die maanden herverdeeld.
                $active = $p->months($n);
                $weights = [];
                foreach ($season as $i => $pct) {
                    $weights[$i] = in_array($i + 1, $active, true) ? $pct : 0.0;
                }
                $sum = array_sum($weights);
                if ($sum <= 0) {
                    $weights = array_map(fn ($i) => in_array($i + 1, $active, true) ? 1.0 : 0.0, array_keys($season));
                    $sum = array_sum($weights);
                }
                $months = array_map(fn ($w) => round($yearly * $w / $sum, 2), $weights);
                $fee = (float) $p->management_fee;
                $media = array_map(fn ($m, $i) => in_array($i + 1, $active, true) ? round(max(0, $m - $fee), 2) : 0.0, $months, array_keys($months));
                $mediaTotal = array_sum($media);
                $rows[] = [
                    'market' => $market,
                    'placement' => $p,
                    'yearly' => round($yearly, 2),
                    'months' => $months,
                    'fee_total' => round($fee * count($active), 2),
                    'active' => $active,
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
        $t = array_fill(0, $this->plan->monthCount(), 0.0);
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
            ? array_fill(0, $this->plan->monthCount(), round((float) $this->plan->total_budget / $this->plan->monthCount(), 2))
            : $this->monthTotals();

        return ['fees' => round($fees, 2), 'media' => round($media, 2), 'commission' => $commission, 'invoice' => $invoice];
    }

    /** Verwachte views en kliks per maand voor één rij (op basis van de mediakost van die maand). */
    public static function expectedByMonth(array $row): array
    {
        $p = $row['placement'];
        $fee = (float) $p->management_fee;
        $out = [];
        foreach ($row['months'] as $i => $v) {
            $media = max(0, $v - (in_array($i + 1, $row['active'], true) ? $fee : 0));
            $out[$i + 1] = [
                'views' => (float) $p->cpm > 0 ? (int) round($media / (float) $p->cpm * 1000) : null,
                'clicks' => (float) $p->cpc > 0 ? (int) round($media / (float) $p->cpc) : null,
            ];
        }

        return $out;
    }

    /**
     * Commissie per maand, alleen op mediakost (nooit op management fee).
     * Bij facturatie "gelijk per maand" ook gelijk verdeeld, anders volgens de mediakost van die maand.
     */
    public function commissionByMonth(?array $rows = null): array
    {
        $rows ??= $this->rows();
        $pct = (float) $this->plan->commission_pct / 100;
        $n = $this->plan->monthCount();
        $media = array_fill(0, $n, 0.0);
        foreach ($rows as $r) {
            $fee = (float) $r['placement']->management_fee;
            foreach ($r['months'] as $i => $v) {
                $media[$i] += $v - (in_array($i + 1, $r['active'], true) ? $fee : 0);
            }
        }
        if ($this->plan->commissionAtEnd()) {
            $out = array_fill(0, $n, 0.0);
            $out[$n - 1] = round(array_sum($media) * $pct, 2);

            return $out;
        }
        if ($this->plan->invoice_mode === 'gelijk') {
            return array_fill(0, $n, round(array_sum($media) * $pct / $n, 2));
        }

        return array_map(fn ($m) => round($m * $pct, 2), $media);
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
            $activeAmounts = array_values(array_filter($r['months'], fn ($v, $i) => in_array($i + 1, $r['active'], true), ARRAY_FILTER_USE_BOTH));
            $min = $activeAmounts ? min($activeAmounts) : 0;
            if ($r['placement']->management_fee > 0 && $min < (float) $r['placement']->management_fee) {
                $w[] = "Bij {$r['market']->name} · {$r['placement']->channel} is de management fee in sommige maanden hoger dan het maandbudget.";
            }
        }

        return $w;
    }
}
