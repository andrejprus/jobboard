<?php

namespace App\Models\Tasks;

use App\Enums\Tasks\TaskStatus;
use App\Models\Applications\Application;
use App\Models\Jobs\JobListing;
use App\Models\Media\Concerns\HasRecruitmentDocuments;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class RecruitmentTask extends Model
{
    use HasRecruitmentDocuments;

    protected $guarded = ['id'];

    /** @param Builder<self> $tasks */
    public function scopeDue(Builder $tasks): void
    {
        $tasks->where('due_at', '<=', now())->where('status', '!=', TaskStatus::Done);
    }

    /** @return BelongsTo<Application, $this> */
    public function application(): BelongsTo
    {
        return $this->belongsTo(Application::class);
    }

    /** @return BelongsTo<JobListing, $this> */
    public function job(): BelongsTo
    {
        return $this->belongsTo(JobListing::class);
    }

    /** @return BelongsTo<self, $this> */
    public function ownTask(): BelongsTo
    {
        return $this->belongsTo(self::class, $this->getKeyName());
    }
}
