<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Placement extends Model
{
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
