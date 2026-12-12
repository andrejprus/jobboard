<?php

namespace App\Models\Notifications;

use App\Models\Companies\Company;
use App\Models\Users\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property CarbonImmutable|null $in_app_until
 * @property CarbonImmutable|null $email_until
 */
final class SavedSearchDelivery extends Model
{
    protected $fillable = ['user_id', 'company_id', 'context_key', 'in_app_until', 'email_until'];

    protected function casts(): array
    {
        return ['in_app_until' => 'immutable_datetime', 'email_until' => 'immutable_datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Company, $this> */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public static function contextKey(User $actor, ?Company $company): string
    {
        return $actor->id.'/'.($company->id ?? 'jobs');
    }
}
