<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory;

    protected $fillable = [
        'discord_id', 'discord_username', 'discord_global_name', 'discord_avatar', 'last_login_at',
    ];

    // `role` is deliberately not mass-assignable.
    protected $hidden = ['remember_token', 'discord_id'];

    protected function casts(): array
    {
        return ['last_login_at' => 'datetime'];
    }

    public function playerProfile(): HasOne
    {
        return $this->hasOne(PlayerProfile::class);
    }

    public function gameAccounts(): HasMany
    {
        return $this->hasMany(GameAccount::class);
    }

    public function registrations(): HasMany
    {
        return $this->hasMany(EventRegistration::class);
    }

    public function isAdmin(): bool
    {
        return $this->role === 'admin';
    }
}
