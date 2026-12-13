<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Activity extends Model
{
    protected $table = 'activity_log';

    public $timestamps = false;

    protected $fillable = ['user_id', 'client_id', 'plan_id', 'action', 'details', 'ip', 'created_at'];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Spoor van wie wat zag of wijzigde. */
    public static function record(string $action, ?Plan $plan = null, ?Client $client = null, ?string $details = null): void
    {
        static::create([
            'user_id' => auth()->id(),
            'client_id' => $client?->id ?? $plan?->client_id,
            'plan_id' => $plan?->id,
            'action' => $action,
            'details' => $details,
            'ip' => request()?->ip(),
            'created_at' => now(),
        ]);
    }
}
