<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DuoMember extends Model
{
    protected $guarded = ['*'];

    public function duo(): BelongsTo
    {
        return $this->belongsTo(Duo::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
