<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Str;

class Event extends Model
{
    use HasFactory;

    public const PUBLIC_STATUSES = ['published', 'completed', 'cancelled'];

    // `slug`, `status` and `created_by` are deliberately not mass-assignable.
    protected $fillable = [
        'title', 'description', 'game', 'mode', 'starts_at', 'registration_opens_at',
        'registration_closes_at', 'check_in_minutes', 'capacity', 'requires_approval',
    ];

    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'registration_opens_at' => 'datetime',
            'registration_closes_at' => 'datetime',
            'check_in_minutes' => 'integer',
            'capacity' => 'integer',
            'requires_approval' => 'boolean',
        ];
    }

    public function registrations(): HasMany
    {
        return $this->hasMany(EventRegistration::class);
    }

    public function tournament(): HasOne
    {
        return $this->hasOne(Tournament::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function isPublic(): bool
    {
        return in_array($this->status, self::PUBLIC_STATUSES, true);
    }

    public function checkInOpensAt()
    {
        return $this->starts_at->copy()->subMinutes($this->check_in_minutes);
    }

    /** Argument for withCount()/loadCount(): the three numbers every listing needs, in one query. */
    public static function countSpec(): array
    {
        return [
            'registrations as registered_count' => fn ($q) => $q->whereIn('status', ['registered', 'checked_in']),
            'registrations as waitlist_count' => fn ($q) => $q->where('status', 'waitlisted'),
            'registrations as pending_count' => fn ($q) => $q->where('status', 'pending'),
        ];
    }

    /** URL-safe, unique and permanent: the slug never changes after creation. */
    public static function makeSlug(string $title): string
    {
        $base = Str::limit(Str::slug($title) ?: 'event', 60, '');

        do {
            $slug = $base.'-'.Str::lower(Str::random(4));
        } while (self::where('slug', $slug)->exists());

        return $slug;
    }
}
