<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Task extends Model
{
    public const STATUSES = ['open' => 'Open', 'bezig' => 'Bezig', 'klaar' => 'Klaar'];

    public const VISIBILITY = ['intern' => 'Alleen intern', 'klant' => 'Ook klant', 'partner' => 'Ook klant en partner'];

    protected $fillable = ['title', 'description', 'due_on', 'status', 'visibility', 'assignee_id', 'created_by'];

    protected function casts(): array
    {
        return ['due_on' => 'date'];
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assignee_id');
    }
}
