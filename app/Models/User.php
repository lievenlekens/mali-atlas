<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    use Notifiable;

    public const ROLES = [
        'beheerder' => 'Beheerder (Mali Media)',
        'accountmanager' => 'Accountmanager (Mali Media)',
        'uitvoerder' => 'Uitvoerder (Mali Media)',
        'extern' => 'Extern (klant of partner)',
    ];

    protected $fillable = ['name', 'email', 'password', 'role', 'organisation', 'language'];

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return ['email_verified_at' => 'datetime', 'last_login_at' => 'datetime', 'invited_at' => 'datetime', 'password' => 'hashed'];
    }

    public function clients(): BelongsToMany
    {
        return $this->belongsToMany(Client::class)->withPivot('access_role', 'expires_on')->withTimestamps();
    }

    public function isInternal(): bool
    {
        return in_array($this->role, ['beheerder', 'accountmanager', 'uitvoerder'], true);
    }

    public function isAdmin(): bool
    {
        return $this->role === 'beheerder';
    }

    public function roleLabel(): string
    {
        return self::ROLES[$this->role] ?? $this->role;
    }
}
