<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Client extends Model
{
    public const ACCESS_ROLES = [
        'team' => 'Team Mali Media',
        'klant_beslisser' => 'Klant: beslisser',
        'klant_medewerker' => 'Klant: medewerker',
        'partner' => 'Partner of agency',
    ];

    protected $fillable = ['name', 'language', 'notes'];

    public function plans(): HasMany
    {
        return $this->hasMany(Plan::class)->orderByDesc('year')->orderBy('name');
    }

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class)->withPivot('access_role', 'expires_on')->withTimestamps();
    }
}
