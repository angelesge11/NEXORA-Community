<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EventRegistration extends Model
{
    use HasFactory;

    // Nothing is mass-assignable: the service sets every field explicitly.
    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'queued_at' => 'datetime',
            'checked_in_at' => 'datetime',
        ];
    }

    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** 1 = next to be promoted. Null unless waitlisted. */
    public function waitlistPosition(): ?int
    {
        if ($this->status !== 'waitlisted') {
            return null;
        }

        $ahead = self::query()
            ->where('event_id', $this->event_id)
            ->where('status', 'waitlisted')
            ->where(fn ($q) => $q->where('queued_at', '<', $this->queued_at)
                ->orWhere(fn ($q2) => $q2->where('queued_at', $this->queued_at)->where('id', '<', $this->id)))
            ->count();

        return $ahead + 1;
    }
}
