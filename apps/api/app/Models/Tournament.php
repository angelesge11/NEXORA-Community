<?php

namespace App\Models;

use App\Support\Tft\TftRules;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Tournament extends Model
{
    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['rules' => 'array'];
    }

    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    public function rounds(): HasMany
    {
        return $this->hasMany(TournamentRound::class)->orderBy('number');
    }

    public function duos(): HasMany
    {
        return $this->hasMany(Duo::class);
    }

    public function isDoubleUp(): bool
    {
        return $this->format === TftRules::DOUBLE_UP;
    }

    /** Column on lobby_participants that identifies an entrant for this format. */
    public function entrantColumn(): string
    {
        return $this->isDoubleUp() ? 'duo_id' : 'user_id';
    }

    public function lobbyMax(): int
    {
        return TftRules::lobbyMax($this->format);
    }
}
