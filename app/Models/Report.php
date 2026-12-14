<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Een opgeladen maandrapport (PDF, CSV of Excel). */
class Report extends Model
{
    protected $fillable = ['plan_id', 'month', 'title', 'path', 'original_name', 'size', 'visible_to_client', 'processed_at', 'uploaded_by'];

    protected function casts(): array
    {
        return ['visible_to_client' => 'boolean', 'processed_at' => 'datetime'];
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    public function extension(): string
    {
        return strtolower(pathinfo($this->original_name, PATHINFO_EXTENSION));
    }

    public function readable(): bool
    {
        return in_array($this->extension(), ['csv', 'txt', 'tsv', 'xlsx', 'pptx'], true);
    }
}
