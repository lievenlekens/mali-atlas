<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Advertentiebeeld uit een maandrapport, getoond bij de resultaten van die maand. */
class AdCreative extends Model
{
    protected $fillable = ['plan_id', 'report_id', 'month', 'channel', 'market', 'caption', 'path', 'width', 'height', 'visible', 'position'];

    protected function casts(): array
    {
        return ['visible' => 'boolean'];
    }

    public function reactions(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(AdReaction::class, 'ad_creative_id');
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }
}
