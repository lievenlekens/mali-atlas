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

    /** Btw-regeling volgens de vestiging van de klant. Alle bedragen in Atlas zijn zonder btw. */
    public const VAT_REGIMES = [
        'be' => ['label' => 'België: 21% btw bovenop de bedragen', 'rate' => 21],
        'eu' => ['label' => 'Ander EU-land met btw-nummer: btw verlegd, geen btw', 'rate' => 0],
        'non_eu' => ['label' => 'Buiten de EU: geen btw', 'rate' => 0],
    ];

    protected $fillable = ['name', 'language', 'notes', 'country', 'vat_number', 'vat_regime'];

    public function vatRate(): float
    {
        return (float) (self::VAT_REGIMES[$this->vat_regime ?? 'be']['rate'] ?? 21);
    }

    /** Korte zin voor bij de bedragen, in de taal van de huidige weergave. */
    public function vatNote(): string
    {
        return __('atlas.vat_note_'.($this->vat_regime ?: 'be'));
    }

    public function plans(): HasMany
    {
        return $this->hasMany(Plan::class)->orderByDesc('year')->orderBy('name');
    }

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class)->withPivot('access_role', 'expires_on')->withTimestamps();
    }
}
