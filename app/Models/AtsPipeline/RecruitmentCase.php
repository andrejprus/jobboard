<?php

namespace App\Models\AtsPipeline;

use App\Enums\Applications\ApplicationStatus;
use App\Models\Applications\Application;
use App\Models\JobCategories\ReferenceEntry;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class RecruitmentCase extends Model
{
    /** @return BelongsTo<Application, $this> */
    public function application(): BelongsTo
    {
        return $this->belongsTo(Application::class);
    }

    /** @return BelongsTo<ReferenceEntry, $this> */
    public function closingReason(): BelongsTo
    {
        return $this->belongsTo(ReferenceEntry::class, 'closing_reason_reference_id');
    }

    protected function casts(): array
    {
        return ['public_status' => ApplicationStatus::class];
    }
}
