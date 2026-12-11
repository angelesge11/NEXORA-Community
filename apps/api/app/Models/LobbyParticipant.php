<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LobbyParticipant extends Model
{
    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['placement' => 'integer', 'points' => 'integer'];
    }

    public function lobby(): BelongsTo
    {
        return $this->belongsTo(GameLobby::class, 'lobby_id');
    }

    public function round(): BelongsTo
    {
        return $this->belongsTo(TournamentRound::class, 'round_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function duo(): BelongsTo
    {
        return $this->belongsTo(Duo::class);
    }
}
