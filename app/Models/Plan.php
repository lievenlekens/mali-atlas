<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;

class Plan extends Model
{
    public const STATUSES = ['concept' => 'Concept', 'goedgekeurd' => 'Goedgekeurd', 'actief' => 'Actief', 'afgesloten' => 'Afgesloten'];

    public const MONTHS = ['jan', 'feb', 'mrt', 'apr', 'mei', 'jun', 'jul', 'aug', 'sep', 'okt', 'nov', 'dec'];

    /** Standaard seizoensverdeling, zoals in het Malta-plan van Mali Media. */
    public const DEFAULT_SEASON = [5, 8, 8, 9, 9, 9, 9, 9, 9, 9, 8, 8];

    protected $fillable = ['name', 'year', 'start_month', 'month_count', 'total_budget', 'status', 'season', 'objectives', 'commission_partner', 'commission_pct', 'invoice_mode', 'internal_notes', 'share_budget', 'share_commission'];

    protected function casts(): array
    {
        return ['season' => 'array', 'shared_at' => 'datetime', 'share_budget' => 'boolean', 'share_commission' => 'boolean', 'total_budget' => 'decimal:2', 'commission_pct' => 'decimal:2'];
    }

    /** Aantal maanden van de campagne (1-24). */
    public function monthCount(): int
    {
        return max(1, min(24, (int) ($this->month_count ?: 12)));
    }

    public function startMonth(): int
    {
        return max(1, min(12, (int) ($this->start_month ?: 1)));
    }

    /** Planmaanden 1..n. */
    public function monthRange(): array
    {
        return range(1, $this->monthCount());
    }

    /** Kalenderjaar en -maand van planmaand $i (1 = eerste maand van de campagne). */
    public function calendar(int $i): array
    {
        $z = $this->startMonth() - 1 + $i - 1;

        return [(int) $this->year + intdiv($z, 12), $z % 12 + 1];
    }

    /** Planmaand voor een kalendermaand, of null buiten de periode. */
    public function indexOf(int $year, int $month): ?int
    {
        $i = ($year - (int) $this->year) * 12 + $month - $this->startMonth() + 1;

        return $i >= 1 && $i <= $this->monthCount() ? $i : null;
    }

    /** Eerste planmaand die in kalendermaand $m (1-12) valt, of null. */
    public function indexOfCalendarMonth(int $m): ?int
    {
        foreach ($this->monthRange() as $i) {
            if ($this->calendar($i)[1] === $m) {
                return $i;
            }
        }

        return null;
    }

    /** Campagnes die geen kalenderjaar beslaan: de commissie is één factuur op het einde. */
    public function commissionAtEnd(): bool
    {
        return ! $this->isCalendarYear();
    }

    /** Het jaar waarin de meeste maanden van de campagne vallen (bij gelijkstand het latere). */
    public function mainYear(): int
    {
        $count = collect($this->monthRange())->countBy(fn ($i) => $this->calendar($i)[0]);
        $max = $count->max();

        return (int) $count->filter(fn ($c) => $c === $max)->keys()->max();
    }

    /** Kalendermaanden (1-12) waarin de campagne loopt in jaar $year. */
    public function monthsInYear(int $year): array
    {
        return collect($this->monthRange())->map(fn ($i) => $this->calendar($i))->filter(fn ($c) => $c[0] === $year)->map(fn ($c) => $c[1])->values()->all();
    }

    public function isCalendarYear(): bool
    {
        return $this->startMonth() === 1 && $this->monthCount() === 12;
    }

    public function crossesYear(): bool
    {
        return $this->startMonth() + $this->monthCount() - 1 > 12;
    }

    /** Korte naam van planmaand $i, bv. "jan". */
    public function monthName(int $i): string
    {
        return self::MONTHS[$this->calendar($i)[1] - 1] ?? '?';
    }

    /** Korte namen van alle planmaanden. */
    public function monthNames(): array
    {
        return array_map(fn ($i) => $this->monthName($i), $this->monthRange());
    }

    /** Korte namen van de planmaanden in de taal van de gebruiker (index 0 = eerste planmaand). */
    public function localNames(): array
    {
        $names = __('atlas.months');

        return array_map(fn ($i) => $names[$this->calendar($i)[1] - 1] ?? '?', $this->monthRange());
    }

    /** Volledige naam in de taal van de gebruiker, bv. "januari". */
    public function monthLong(int $i): string
    {
        return __('atlas.months_long')[$this->calendar($i)[1] - 1] ?? '?';
    }

    /** Maand met jaar, bv. "jan 2027". */
    public function monthWithYear(int $i, bool $long = false): string
    {
        return ($long ? $this->monthLong($i) : $this->monthName($i)).' '.$this->calendar($i)[0];
    }

    /** Periode als tekst: "2026" voor een kalenderjaar, anders "dec 2026 – feb 2027". */
    public function period(): string
    {
        if ($this->isCalendarYear()) {
            return (string) $this->year;
        }
        $a = $this->calendar(1);
        $b = $this->calendar($this->monthCount());

        return $this->monthName(1).($a[0] !== $b[0] ? ' '.$a[0] : '').' – '.$this->monthName($this->monthCount()).' '.$b[0];
    }

    /** Laatste planmaand die volledig voorbij is (0 = nog geen). */
    public function lastPastMonth(): int
    {
        $prev = now()->subMonthNoOverflow();
        for ($i = $this->monthCount(); $i >= 1; $i--) {
            [$y, $m] = $this->calendar($i);
            if ($y * 12 + $m <= $prev->year * 12 + $prev->month) {
                return $i;
            }
        }

        return 0;
    }

    /** Planmaand van vandaag, of null buiten de periode. */
    public function currentMonth(): ?int
    {
        return $this->indexOf((int) now()->year, (int) now()->month);
    }

    /** Standaard seizoen over de planmaanden, volgens de kalendermaand, opgeteld 100. */
    public function defaultSeason(): array
    {
        $w = array_map(fn ($i) => (float) self::DEFAULT_SEASON[$this->calendar($i)[1] - 1], $this->monthRange());
        $sum = array_sum($w) ?: 1;

        return array_map(fn ($v) => round($v / $sum * 100, 2), $w);
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function markets(): HasMany
    {
        return $this->hasMany(Market::class)->orderBy('position')->orderBy('id');
    }

    public function placements(): HasManyThrough
    {
        return $this->hasManyThrough(Placement::class, Market::class);
    }

    public function decisions(): HasMany
    {
        return $this->hasMany(Decision::class)->orderByDesc('decided_on')->orderByDesc('id');
    }

    public function tasks(): HasMany
    {
        return $this->hasMany(Task::class)->orderByRaw("status = 'klaar'")->orderBy('due_on');
    }

    public function isShared(): bool
    {
        return $this->shared_at !== null;
    }

    public function settlements(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(CommissionSettlement::class)->orderBy('month');
    }

    public function reports(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(Report::class)->orderByDesc('month')->orderByDesc('id');
    }

    public function results(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(Result::class);
    }

    public function creatives(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(AdCreative::class)->orderBy('month')->orderBy('position');
    }

    public function benchmarks(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(Benchmark::class);
    }

    public function highlights(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(Highlight::class)->orderBy('month');
    }
}
