<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Placement extends Model
{
    /** Vaste keuzes voor het kanaalveld; vrije tekst blijft altijd mogelijk. */
    public const CHANNELS = [
        'Google Ads (zoeken)', 'Google Display', 'YouTube', 'Microsoft Ads',
        'Facebook', 'Facebook video', 'Instagram', 'Instagram video', 'TikTok', 'LinkedIn', 'Pinterest', 'Snapchat',
        'ChatGPT Ads', 'GEO-content', 'SEO-content',
        'vakantie.be banner', 'vakantie.be nieuwsbrief', 'Travel Click Network (CPC)', 'Dedicated mailing', 'Partnernetwerk',
        'Programmatic display', 'Influencers', 'Radio', 'Tv', 'Print', 'Buitenreclame',
    ];

    /** Keuzelijst: vaste kanalen plus alles wat al eens gebruikt werd. */
    public static function channelOptions(): array
    {
        return collect(self::CHANNELS)->merge(self::query()->distinct()->pluck('channel'))->unique()->sort(SORT_NATURAL | SORT_FLAG_CASE)->values()->all();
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
