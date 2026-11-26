<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AuditLog extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'admin_audit_logs';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['metadata' => 'array', 'created_at' => 'datetime'];
    }

    public function admin(): BelongsTo
    {
        return $this->belongsTo(User::class, 'admin_id');
    }

    /** Record one administrative change. $metadata must never contain secrets or tokens. */
    public static function record(?User $admin, string $action, string $subjectType, ?int $subjectId, array $metadata = []): self
    {
        $log = new self();
        $log->admin_id = $admin?->id;
        $log->action = $action;
        $log->subject_type = $subjectType;
        $log->subject_id = $subjectId;
        $log->metadata = $metadata ?: null;
        $log->ip_address = $admin ? request()?->ip() : null;
        $log->save();

        return $log;
    }
}
