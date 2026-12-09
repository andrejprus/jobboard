<?php

namespace App\Models;

use App\Support\Audit\ImmutableRecord;
use App\Support\Cabinets\SecurityEventType;
use Database\Factories\SecurityEventFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An authentication or account event (login, logout, block, token). Rows are append-only: create them through
 * App\Support\Security\SecurityEventRecorder, never update or delete them. Credentials are never stored.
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
