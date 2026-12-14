<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Highlight extends Model
{
    protected $fillable = ['plan_id', 'month', 'body', 'visible', 'updated_by'];

    protected function casts(): array
    {
        return ['visible' => 'boolean'];
    }

    /** @return array<int, string> */
    public function lines(): array
    {
        return array_values(array_filter(array_map(fn ($l) => trim(ltrim(trim($l), '-•* ')), preg_split('/\R/', (string) $this->body))));
    }
}
