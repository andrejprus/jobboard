<?php

namespace App\Models\Notifications;

use App\Models\Companies\Company;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property-read string|null $name
 */
final class CandidateActivityEvent extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['user_id', 'company_id', 'actor_id', 'kind', 'subject_id', 'created_at'];

    /** @return BelongsTo<Company, $this> */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /** @return HasMany<self, $this> */
    public function fromSameActor(): HasMany
    {
        return $this->hasMany(self::class, 'actor_id', 'actor_id');
    }

    /** @return HasMany<self, $this> */
    public function fromSameCompany(): HasMany
    {
        return $this->hasMany(self::class, 'company_id', 'company_id');
    }
}
