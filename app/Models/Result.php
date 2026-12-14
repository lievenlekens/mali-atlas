<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Bevestigd resultaat van één kanaal in één maand. */
class Result extends Model
{
    protected $fillable = ['plan_id', 'placement_id', 'month', 'impressions', 'clicks', 'reach', 'cpm', 'cpc', 'spend', 'report_id', 'confirmed_by'];

    protected function casts(): array
    {
        return ['spend' => 'decimal:2', 'cpm' => 'float', 'cpc' => 'float'];
    }

    public function placement(): BelongsTo
    {
        return $this->belongsTo(Placement::class);
    }
}
