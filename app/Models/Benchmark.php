<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Marktgemiddelde uit een maandrapport (bv. Facebook CPC € 0,50 tegenover € 0,30 voor de klant). */
class Benchmark extends Model
{
    protected $fillable = ['plan_id', 'report_id', 'month', 'channel', 'metric', 'market', 'value', 'source'];

    protected function casts(): array
    {
        return ['market' => 'float', 'value' => 'float'];
    }

    /** Lager is beter voor kosten (CPC, CPM), hoger voor CTR. */
    public function better(): ?bool
    {
        if ($this->market === null || $this->value === null) {
            return null;
        }

        return $this->metric === 'ctr' ? $this->value >= $this->market : $this->value <= $this->market;
    }
}
