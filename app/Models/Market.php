<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Market extends Model
{
    protected $fillable = ['name', 'share_pct', 'position'];

    protected function casts(): array
    {
        return ['share_pct' => 'decimal:2'];
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    public function placements(): HasMany
    {
        return $this->hasMany(Placement::class)->orderBy('position')->orderBy('id');
    }
}
