<?php

namespace App\Models\Audit;

use App\Models\Users\User;
use App\Support\Audit\ImmutableRecord;
use Database\Factories\Audit\AuditLogFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * One row of the audit trail: who (`actor_id`) did what (`action`) to which record (`subject`), from which
 * address. Rows are append-only: create them through App\Services\Audit\AuditLogger, never update or delete them.
 *
 * @property array<string, mixed>|null $meta
 */
class AuditLog extends Model
{
    /** @use HasFactory<AuditLogFactory> */
    use HasFactory, ImmutableRecord;

    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['meta' => 'array'];
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }

    public function subject(): MorphTo
    {
        return $this->morphTo();
    }
}
