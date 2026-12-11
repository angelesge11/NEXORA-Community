<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Duo extends Model
{
    protected $table = 'duos';

    protected $guarded = ['*'];

    public function tournament(): BelongsTo
    {
        return $this->belongsTo(Tournament::class);
    }

    public function members(): HasMany
    {
        return $this->hasMany(DuoMember::class)->orderBy('id');
    }
}
