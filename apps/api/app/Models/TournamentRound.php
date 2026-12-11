<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TournamentRound extends Model
{
    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['published_at' => 'datetime', 'number' => 'integer'];
    }

    public function tournament(): BelongsTo
    {
        return $this->belongsTo(Tournament::class);
    }

    public function lobbies(): HasMany
    {
        return $this->hasMany(GameLobby::class, 'round_id')->orderBy('number');
    }

    public function isPublished(): bool
    {
        return $this->status === 'published';
    }
}
