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

    protected $fillable = ['name', 'year', 'total_budget', 'status', 'season', 'objectives', 'commission_partner', 'commission_pct', 'invoice_mode', 'internal_notes', 'share_budget', 'share_commission'];

    protected function casts(): array
    {
        return ['season' => 'array', 'shared_at' => 'datetime', 'share_budget' => 'boolean', 'share_commission' => 'boolean', 'total_budget' => 'decimal:2', 'commission_pct' => 'decimal:2'];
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
