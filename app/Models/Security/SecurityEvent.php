<?php

namespace App\Models\Security;

use App\Enums\Security\SecurityEventType;
use App\Models\Users\User;
use App\Support\Audit\ImmutableRecord;
use Database\Factories\Security\SecurityEventFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An authentication or account event (login, logout, block, token). Rows are append-only: create them through
 * App\Services\Security\SecurityEventRecorder, never update or delete them. Credentials are never stored.
 *
 * @property SecurityEventType $type
 */
class SecurityEvent extends Model
{
    /** @use HasFactory<SecurityEventFactory> */
    use HasFactory, ImmutableRecord;

    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'type' => SecurityEventType::class,
            'meta' => 'array',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
