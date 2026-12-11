<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class GameLobby extends Model
{
    protected $guarded = ['*'];

    public function round(): BelongsTo
    {
        return $this->belongsTo(TournamentRound::class, 'round_id');
    }

    public function participants(): HasMany
    {
        return $this->hasMany(LobbyParticipant::class, 'lobby_id')->orderByRaw('placement IS NULL')->orderBy('placement')->orderBy('id');
    }
}
