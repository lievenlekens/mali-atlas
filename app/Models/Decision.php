<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Decision extends Model
{
    protected $fillable = ['decided_on', 'title', 'reason', 'decided_by', 'budget_impact', 'visibility', 'user_id'];

    protected function casts(): array
    {
        return ['decided_on' => 'date', 'budget_impact' => 'decimal:2'];
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
