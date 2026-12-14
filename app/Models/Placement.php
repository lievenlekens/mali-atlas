<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Placement extends Model
{
    /** Vaste keuzes voor het kanaalveld, per groep; vrije tekst blijft altijd mogelijk. */
    public const CHANNEL_GROUPS = [
        'Zoeken' => ['Google Ads (zoeken)', 'Microsoft Ads', 'ChatGPT Ads'],
        'Social' => ['Facebook', 'Facebook video', 'Instagram', 'Instagram video', 'TikTok', 'LinkedIn', 'Pinterest', 'Snapchat', 'Influencers'],
        'Display en video' => ['Google Display', 'YouTube', 'Programmatic display'],
        'Eigen media Mali Media' => ['vakantie.be banner', 'vakantie.be nieuwsbrief', 'Travel Click Network (CPC)', 'Dedicated mailing', 'Partnernetwerk'],
        'Content' => ['GEO-content', 'SEO-content'],
        'Offline' => ['Radio', 'Tv', 'Print', 'Buitenreclame'],
    ];

    /** Keuzelijst voor kanalen: vaste groepen plus eerder gebruikte kanalen die er nog niet in staan. */
    public static function channelOptions(): array
    {
        $fixed = collect(self::CHANNEL_GROUPS)->flatten()->map(fn ($c) => mb_strtolower($c))->all();
        $used = self::query()->distinct()->orderBy('channel')->pluck('channel')
            ->reject(fn ($c) => in_array(mb_strtolower($c), $fixed, true))->values()->all();

        return self::CHANNEL_GROUPS + ($used ? ['Eerder gebruikt' => $used] : []);
    }

    public static function partnerOptions(): array
    {
        $used = self::query()->whereNotNull('media_partner')->distinct()->orderBy('media_partner')->pluck('media_partner')->all();

        return $used ? ['Eerder gebruikt' => $used] : [];
    }

    protected $fillable = ['channel', 'subgroup', 'media_partner', 'share_pct', 'cpm', 'cpc', 'management_fee', 'booked_amount', 'invoiced_amount', 'realised_amount', 'tracked_on', 'active_months', 'season', 'visible_to_partners', 'position'];

    protected function casts(): array
    {
        return [
            'share_pct' => 'decimal:2', 'cpm' => 'decimal:2', 'cpc' => 'decimal:2', 'management_fee' => 'decimal:2',
            'booked_amount' => 'decimal:2', 'invoiced_amount' => 'decimal:2', 'realised_amount' => 'decimal:2', 'tracked_on' => 'date',
            'visible_to_partners' => 'boolean', 'active_months' => 'array', 'season' => 'array'];
    }

    /** Naam zoals getoond: het kanaal, met de opdeling erachter als die er is ("ChatGPT ads · Wellness"). */
    public function label(): string
    {
        return $this->subgroup ? $this->channel.' · '.$this->subgroup : (string) $this->channel;
    }

    private function planMonths(): int
    {
        return $this->market?->plan?->monthCount() ?? 12;
    }

    /** Planmaanden (1..n) waarin het kanaal loopt. Leeg = de hele periode. */
    public function months(?int $n = null): array
    {
        $n ??= $this->planMonths();
        $m = array_values(array_unique(array_filter(array_map('intval', (array) ($this->active_months ?? [])), fn ($x) => $x >= 1 && $x <= $n)));
        sort($m);

        return $m ?: range(1, $n);
    }

    public function runsAllYear(): bool
    {
        return count($this->months()) === $this->planMonths();
    }

    /** Korte omschrijving, bv. "apr – aug" of "jan, mrt, okt". */
    public function monthsLabel(): string
    {
        $m = $this->months();
        if (count($m) === $this->planMonths()) {
            return 'Hele periode';
        }
        $plan = $this->market?->plan;
        $name = fn ($x) => $plan ? $plan->monthName($x) : (Plan::MONTHS[$x - 1] ?? '?');
        $consecutive = $m === range($m[0], end($m));

        return $consecutive && count($m) > 2
            ? $name($m[0]).' – '.$name(end($m))
            : implode(', ', array_map($name, $m));
    }

    public function market(): BelongsTo
    {
        return $this->belongsTo(Market::class);
    }
}
