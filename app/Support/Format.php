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
                    .($months->count() === 1 && $months->first() < 12 ? ' ('.$months->first().' '.__('atlas.months_word').')' : '');
            })->values()->join('; ');
    }

    public static function date($d): string
    {
        return $d ? \Illuminate\Support\Carbon::parse($d)->format('d-m-Y') : '';
    }
}
