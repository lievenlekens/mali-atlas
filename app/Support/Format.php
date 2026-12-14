<?php

namespace App\Support;

/** Notatie volgens de stijlgids: punt als duizendtal, komma als decimaal. */
class Format
{
    public static function eur($v, int $dec = 0): string
    {
        return '€ '.number_format((float) $v, $dec, ',', '.');
    }

    public static function num($v, int $dec = 0): string
    {
        return number_format((float) $v, $dec, ',', '.');
    }

    public static function pct($v): string
    {
        $v = (float) $v;

        return (fmod($v, 1.0) == 0.0 ? number_format($v, 0, ',', '.') : number_format($v, 2, ',', '.')).'%';
    }

    /** Verschil tegenover een verwachting als afwijking: +21%, −3%, 0%. */
    public static function diffPct($got, $want, int $dec = 0): string
    {
        if (! $want) {
            return '';
        }
        $d = round(((float) $got / (float) $want - 1) * 100, $dec);
        if ($d == 0.0) {
            return '0%';
        }

        return ($d > 0 ? '+' : '−').number_format(abs($d), $dec, ',', '.').'%';
    }

    /** Landcode voor een marktnaam (voor de landenbolletjes), of null als het geen gekend land is. */
    public static function countryCode(string $name): ?string
    {
        $n = mb_strtolower(trim($name));
        $map = ['be' => ['belgië', 'belgie', 'belgium', 'belgique', 'be', 'vlaanderen', 'wallonië'], 'lu' => ['luxemburg', 'luxembourg', 'lu', 'lux'],
            'nl' => ['nederland', 'netherlands', 'pays-bas', 'nl'], 'fr' => ['frankrijk', 'france', 'fr'], 'de' => ['duitsland', 'germany', 'deutschland', 'allemagne', 'de'],
            'mt' => ['malta', 'malte', 'mt'], 'uk' => ['verenigd koninkrijk', 'uk', 'united kingdom', 'groot-brittannië', 'engeland'], 'it' => ['italië', 'italy', 'italie', 'it'],
            'es' => ['spanje', 'spain', 'espagne', 'es'], 'pt' => ['portugal', 'pt'], 'at' => ['oostenrijk', 'austria', 'at'], 'ch' => ['zwitserland', 'switzerland', 'suisse', 'ch']];
        foreach ($map as $code => $names) {
            if (in_array($n, $names, true)) {
                return $code;
            }
        }

        return null;
    }

    /** Uitleg van de management fee, bv. "€ 150 per kanaal per maand, voor 5 kanalen in België". */
    public static function feeExplain(array $rows): string
    {
        return collect($rows)
            ->filter(fn ($r) => (float) $r['placement']->management_fee > 0)
            ->groupBy(fn ($r) => (string) (float) $r['placement']->management_fee)
            ->map(function ($g, $fee) {
                $markets = $g->map(fn ($r) => $r['market']->name)->unique()->values();
                $months = $g->map(fn ($r) => count($r['active']))->unique();

                return self::eur((float) $fee).' '.__('atlas.fee_per_channel_month').', '.__('atlas.fee_for').' '.$g->count().' '
                    .($g->count() === 1 ? __('atlas.channel_one') : mb_strtolower(__('atlas.channels'))).' in '.$markets->join(', ', ' '.__('atlas.and').' ')
                    .($months->count() === 1 && $months->first() < ($g->first()['market']->plan?->monthCount() ?? 12) ? ' ('.$months->first().' '.__('atlas.months_word').')' : '');
            })->values()->join('; ');
    }

    /** "Zo rekenen we": dezelfde uitleg voor team en klant. Zonder management fee geen fee in de zin. */
    public static function commissionHow(\App\Models\Plan $plan, array $rows, float $total): string
    {
        $fee = collect($rows)->sum(fn ($r) => (float) $r['placement']->management_fee * count($r['active']));
        $budget = collect($rows)->sum('yearly');
        $feeText = self::feeExplain($rows);
        $a = ['budget' => self::eur($budget), 'fee' => self::eur($fee).($feeText ? ' ('.$feeText.')' : ''), 'media' => self::eur($budget - $fee), 'pct' => self::pct((float) $plan->commission_pct)];
        $noFee = $fee < 0.005;
        if ($plan->commissionAtEnd()) {
            return __($noFee ? 'atlas.commission_how_end' : 'atlas.commission_how_end_fee', $a + ['total' => self::eur($total), 'month' => $plan->monthWithYear($plan->monthCount())]);
        }
        if ($plan->invoice_mode === 'gelijk') {
            return __($noFee ? 'atlas.commission_how_equal_nofee' : 'atlas.commission_how_equal', $a + ['year' => self::eur($total), 'month' => self::eur($total / $plan->monthCount())]);
        }

        return __($noFee ? 'atlas.commission_how_spend_nofee' : 'atlas.commission_how_spend', $a + ['year' => self::eur($total)]);
    }

    /** Kop bij de commissie: "10% op de mediakost", met "niet op de management fee" alleen als er een fee is. */
    public static function commissionBasis(\App\Models\Plan $plan, array $rows): string
    {
        $fee = collect($rows)->sum(fn ($r) => (float) $r['placement']->management_fee);

        return __($fee > 0 ? 'atlas.commission_basis' : 'atlas.commission_basis_nofee', ['pct' => self::pct((float) $plan->commission_pct)]);
    }

    public static function date($d): string
    {
        return $d ? \Illuminate\Support\Carbon::parse($d)->format('d-m-Y') : '';
    }
}
