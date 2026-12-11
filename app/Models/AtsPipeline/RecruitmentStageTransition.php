<?php

namespace App\Models\AtsPipeline;

use App\Models\Applications\Application;
use App\Models\JobCategories\ReferenceEntry;
use App\Models\Users\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class RecruitmentStageTransition extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['application_id', 'company_id', 'actor_id', 'from_stage', 'to_stage', 'public_status', 'created_at'];

    /** @return BelongsTo<Application, $this> */
    public function application(): BelongsTo
    {
        return $this->belongsTo(Application::class);
    }

    /** @return BelongsTo<User, $this> */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }

    /** @return BelongsTo<ReferenceEntry, $this> */
    public function closingReason(): BelongsTo
    {
        return $this->belongsTo(ReferenceEntry::class, 'closing_reason_reference_id');
    }
}
