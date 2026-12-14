<?php

namespace App\Services;

use App\Models\Benchmark;
use App\Models\Plan;
use App\Support\Format;
use Illuminate\Support\Collection;

/**
 * Voorstel voor de hoogtepunten van een maand, uit de bevestigde resultaten en de marktgemiddelden.
 * Het team leest en past aan voor de klant ze ziet.
 */
class Highlights
{
    /** @return array<int, string> */
    public static function suggest(Plan $plan, int $month): array
    {
        $rows = BudgetCalculator::for($plan)->rows();
        $res = $plan->results()->where('month', $month)->get()->keyBy('placement_id');
        if ($res->isEmpty()) {
            return [];
        }
        $multi = collect($rows)->pluck('market.id')->unique()->count() > 1;
        $items = [];
        $byMarket = [];
        $got = 0;
        $want = 0;
        foreach ($rows as $r) {
            $x = $res[$r['placement']->id] ?? null;
            if (! $x) {
                continue;
            }
            $e = BudgetCalculator::expectedByMonth($r)[$month];
            [$f, $ef, $label] = $x->impressions && ($e['views'] ?? 0) > 0 ? ['impressions', 'views', 'views'] : ['clicks', 'clicks', 'kliks'];
            if (! $x->$f || ($e[$ef] ?? 0) <= 0) {
                continue;
            }
            $d = ($x->$f / $e[$ef] - 1) * 100;
            $name = $r['placement']->channel.($multi ? ' in '.$r['market']->name : '');
            $items[] = compact('name', 'd', 'label');
            $byMarket[$r['market']->name][0] = ($byMarket[$r['market']->name][0] ?? 0) + ($f === 'impressions' ? $x->$f : 0);
            $byMarket[$r['market']->name][1] = ($byMarket[$r['market']->name][1] ?? 0) + ($f === 'impressions' ? $e[$ef] : 0);
            if ($f === 'impressions') {
                $got += $x->$f;
                $want += $e[$ef];
            }
        }
        $lines = [];
        if ($want > 0) {
            $lines[] = 'Samen '.Format::num($got).' views, '.self::dev(($got / $want - 1) * 100).' tegenover het plan.';
        }
        $sorted = collect($items)->sortByDesc('d')->values();
        if (($best = $sorted->first()) && $best['d'] >= 3) {
            $lines[] = $best['name'].' haalde '.Format::num(abs(round($best['d']))).'% meer '.$best['label'].' dan verwacht.';
        }
        if ($multi && count($byMarket) > 1) {
            $m = collect($byMarket)->filter(fn ($v) => $v[1] > 0)->map(fn ($v) => ($v[0] / $v[1] - 1) * 100)->sortDesc();
            if ($m->count() > 1 && $m->first() - $m->last() >= 3) {
                $lines[] = $m->keys()->first().' deed het beter dan '.$m->keys()->last().' ('.self::dev($m->first()).' tegenover '.self::dev($m->last()).').';
            }
        }
        $bm = Benchmark::where('plan_id', $plan->id)->where('month', $month)->get();
        $cheap = $bm->filter(fn ($b) => $b->metric === 'cpc' && $b->market > 0 && $b->value > 0)->sortBy(fn ($b) => $b->value / $b->market)->first();
        if ($cheap) {
            $lines[] = $cheap->channel.' kost '.Format::eur($cheap->value, 2).' per klik, tegenover '.Format::eur($cheap->market, 2).' gemiddeld in de markt.';
        }
        if (($worst = $sorted->last()) && $worst['d'] <= -8) {
            $lines[] = $worst['name'].' bleef '.Format::num(abs(round($worst['d']))).'% onder de verwachting; dat volgen we op.';
        }

        return $lines;
    }

    private static function dev(float $d): string
    {
        $r = (int) round($d);

        return ($r > 0 ? '+' : ($r < 0 ? '−' : '')).abs($r).'%';
    }
}
