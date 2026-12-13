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

    public static function date($d): string
    {
        return $d ? \Illuminate\Support\Carbon::parse($d)->format('d-m-Y') : '';
    }
}
