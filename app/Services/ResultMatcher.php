<?php

namespace App\Services;

use Illuminate\Support\Str;

/** Stelt per campagnenaam uit een rapport het kanaal van het plan voor. */
class ResultMatcher
{
    private const MARKET_ALIASES = [
        'belgie' => ['be', 'bel', 'belgie', 'belgium', 'belgique', 'vlaanderen', 'flanders'],
        'luxemburg' => ['lu', 'lux', 'luxemburg', 'luxembourg'],
        'nederland' => ['nl', 'nederland', 'netherlands', 'holland'],
        'frankrijk' => ['fr', 'frankrijk', 'france'],
        'duitsland' => ['de', 'duitsland', 'germany', 'deutschland'],
    ];

    /** @param array $rows rijen van BudgetCalculator::rows() */
    public function __construct(private array $rows) {}

    private static function words(string $s): array
    {
        preg_match_all('/[a-z0-9]+/', Str::lower(Str::ascii($s)), $m);

        return $m[0];
    }

    /** @return array{placement_id: ?int, sure: bool} */
    public function suggest(string $campaign): array
    {
        $w = self::words($campaign);
        $best = null;
        $bestScore = 0;
        $tie = false;
        foreach ($this->rows as $r) {
            $p = $r['placement'];
            $cw = array_values(array_diff(self::words($p->channel), ['ads', 'advertising', 'campagne', 'campaign']));
            if (! $cw) {
                continue;
            }
            $hits = count(array_intersect($cw, $w));
            // Google-campagnes heten vaak "zoeken", "search" of "pmax" zonder het woord google
            if ($hits === 0 && in_array('google', $cw, true) && array_intersect(['search', 'zoeken', 'zoek', 'sea', 'pmax', 'performance', 'adwords'], $w)) {
                $hits = count($cw);
            }
            if ($hits === 0) {
                continue;
            }
            // Alle woorden van het kanaal aanwezig (bv. "facebook video") weegt zwaarder dan alleen "facebook"
            $score = $hits * 10 + ($hits === count($cw) ? 5 : 0) - (count($cw) - $hits) * 3;
            $market = Str::lower(Str::ascii($r['market']->name));
            $aliases = self::MARKET_ALIASES[$market] ?? [$market];
            if (array_intersect($aliases, $w)) {
                $score += 4;
            }
            if ($score > $bestScore) {
                [$best, $bestScore, $tie] = [$p->id, $score, false];
            } elseif ($score === $bestScore) {
                $tie = true;
            }
        }

        return ['placement_id' => $tie ? null : $best, 'sure' => ! $tie && $bestScore >= 19];
    }
}
