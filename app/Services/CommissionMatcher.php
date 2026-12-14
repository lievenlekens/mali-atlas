<?php

namespace App\Services;

use App\Models\Plan;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Stelt per factuurlijn een plan en maand voor, op basis van de omschrijving.
 * Bijvoorbeeld "Commissie Malta oktober 2026" → plan Malta Benelux 2026, oktober.
 */
class CommissionMatcher
{
    private const MONTHS = [
        1 => ['januari', 'january', 'janvier', 'jan'], 2 => ['februari', 'february', 'fevrier', 'février', 'feb', 'febr', 'fev'],
        3 => ['maart', 'march', 'mars', 'mrt', 'mar'], 4 => ['april', 'avril', 'apr', 'avr'], 5 => ['mei', 'may', 'mai'],
        6 => ['juni', 'june', 'juin', 'jun'], 7 => ['juli', 'july', 'juillet', 'jul', 'juil'], 8 => ['augustus', 'august', 'aout', 'août', 'aug'],
        9 => ['september', 'septembre', 'sep', 'sept'], 10 => ['oktober', 'october', 'octobre', 'okt', 'oct'],
        11 => ['november', 'novembre', 'nov'], 12 => ['december', 'decembre', 'décembre', 'dec'],
    ];

    /** Woorden die niets zeggen over het project. */
    private const NOISE = ['plan', 'benelux', 'belgie', 'belgië', 'belgium', 'luxemburg', 'campagne', 'campaign', 'commissie', 'commission', 'media', 'marketing', 'jaarplan', 'mali', 'group'];

    /** @param Collection<Plan> $plans */
    public function __construct(private Collection $plans) {}

    /** Plannen die commissie geven aan dezelfde partner. */
    public static function forPartner(?string $partner): self
    {
        $plans = Plan::with('client')->where('commission_pct', '>', 0)
            ->when($partner, fn ($q) => $q->whereRaw('LOWER(commission_partner) = ?', [mb_strtolower(trim($partner))]))
            ->orderByDesc('year')->get();

        return new self($plans);
    }

    public function plans(): Collection
    {
        return $this->plans;
    }

    private static function words(string $s): array
    {
        $s = Str::lower(Str::ascii($s));
        preg_match_all('/[a-z]{3,}/', $s, $m);

        return $m[0];
    }

    /** Kwartaal in de omschrijving (Q4, kwartaal 4, T4, 4e kwartaal) → "q4". */
    public static function quarter(string $description): ?string
    {
        $d = Str::lower(Str::ascii($description));
        if (preg_match('/\b(?:q|t|kw)\s?([1-4])\b/', $d, $m) || preg_match('/\b([1-4])(?:e|de|ste)?\s*(?:kwartaal|trimestre|quarter)\b/', $d, $m)
            || preg_match('/\b(?:kwartaal|trimestre|quarter)\s*([1-4])\b/', $d, $m)) {
            return 'q'.$m[1];
        }

        return null;
    }

    /** Maanden van een keuze: 1-12 of q1-q4. */
    public static function monthsOf(string|int $choice): array
    {
        if (is_string($choice) && preg_match('/^q([1-4])$/', $choice, $m)) {
            $q = (int) $m[1];

            return [$q * 3 - 2, $q * 3 - 1, $q * 3];
        }

        return [(int) $choice];
    }

    /** @return array{plan: ?Plan, month: int|string|null, sure: bool, why: string} */
    public function suggest(string $description, ?Carbon $invoiceDate, bool $singleLine = true): array
    {
        $words = self::words($description);
        $years = preg_match_all('/\b(20\d\d)\b/', $description, $ym) ? array_map('intval', $ym[1]) : [];

        // Maand uit de omschrijving, anders de maand van de factuur
        $month = null;
        foreach (self::MONTHS as $n => $names) {
            foreach ($names as $name) {
                if (in_array(Str::ascii($name), $words, true)) {
                    $month = $n;
                    break 2;
                }
            }
        }
        if (! $month && preg_match('/\b(0?[1-9]|1[0-2])[\/\-.](20\d\d)\b/', $description, $mm)) {
            $month = (int) $mm[1];
            $years[] = (int) $mm[2];
        }
        $quarter = self::quarter($description);
        $monthFromText = (bool) $month || (bool) $quarter;
        $month = $quarter ?? $month ?? $invoiceDate?->month;
        $year = $years[0] ?? $invoiceDate?->year;

        $best = null;
        $bestScore = 0;
        $tie = false;
        foreach ($this->plans as $p) {
            $key = array_diff(array_unique(array_merge(self::words($p->name), self::words($p->client->name ?? ''))), self::NOISE, self::words('Glenaki'));
            $hits = count(array_intersect($key, $words));
            if ($hits === 0) {
                continue;
            }
            $score = $hits * 10 + ((int) $p->year === (int) $year ? 5 : 0);
            if ($score > $bestScore) {
                [$best, $bestScore, $tie] = [$p, $score, false];
            } elseif ($score === $bestScore) {
                $tie = true;
            }
        }
        if ($tie) {
            return ['plan' => null, 'month' => $month, 'sure' => false, 'why' => 'meerdere plannen passen'];
        }
        if (! $best && $singleLine && $this->plans->where('year', $year)->count() === 1) {
            // Maar één plan bij deze partner in dat jaar: dat is het waarschijnlijk
            return ['plan' => $this->plans->firstWhere('year', $year), 'month' => $month, 'sure' => false, 'why' => 'enige plan in '.$year];
        }

        return [
            'plan' => $best, 'month' => $month,
            'sure' => $best !== null && (int) $best->year === (int) $year,
            'why' => $best ? 'naam in omschrijving'.($monthFromText ? ($quarter ? ', kwartaal in omschrijving' : ', maand in omschrijving') : ', maand van de factuur') : 'geen plan herkend',
        ];
    }
}
