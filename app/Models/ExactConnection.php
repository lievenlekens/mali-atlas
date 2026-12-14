<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Eén koppeling met Exact Online voor heel Atlas. Tokens worden versleuteld bewaard. */
class ExactConnection extends Model
{
    protected $fillable = ['access_token', 'refresh_token', 'expires_at', 'division', 'division_name', 'connected_by'];

    protected $hidden = ['access_token', 'refresh_token'];

    protected function casts(): array
    {
        return ['access_token' => 'encrypted', 'refresh_token' => 'encrypted', 'expires_at' => 'datetime'];
    }
}
