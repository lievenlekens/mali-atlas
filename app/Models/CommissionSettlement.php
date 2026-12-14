<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Commissie-afrekening per maand: factuur van de partner en wanneer wij betaalden. */
class CommissionSettlement extends Model
{
    protected $fillable = ['plan_id', 'month', 'partner_invoice_number', 'partner_invoice_date', 'partner_invoice_amount', 'paid_on', 'exact_entry_id', 'exact_line_id', 'exact_line_description', 'exact_open', 'exact_checked_at'];

    protected function casts(): array
    {
        return ['partner_invoice_date' => 'date', 'paid_on' => 'date', 'partner_invoice_amount' => 'decimal:2', 'exact_open' => 'boolean', 'exact_checked_at' => 'datetime'];
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }
}
