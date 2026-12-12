<?php

namespace App\Models\Notifications;

use App\Models\Users\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property array<string,mixed>|null $details
 * @property-read string|null $actor_name
 */
final class RecruitmentActivity extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['company_id', 'actor_id', 'action', 'subject_type', 'subject_id', 'details'];

    /** @return BelongsTo<User, $this> */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }

    protected function casts(): array
    {
        return ['details' => 'array'];
    }
}
