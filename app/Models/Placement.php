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

    protected $fillable = ['channel', 'media_partner', 'share_pct', 'cpm', 'cpc', 'management_fee', 'visible_to_partners', 'position'];

    protected function casts(): array
    {
        return ['share_pct' => 'decimal:2', 'cpm' => 'decimal:2', 'cpc' => 'decimal:2', 'management_fee' => 'decimal:2', 'visible_to_partners' => 'boolean'];
    }

    public function market(): BelongsTo
    {
        return $this->belongsTo(Market::class);
    }
}
