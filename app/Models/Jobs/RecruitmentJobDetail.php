<?php

namespace App\Models\Jobs;

use App\Enums\Jobs\JobPriority;
use App\Models\Users\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property JobPriority $priority
 */
final class RecruitmentJobDetail extends Model
{
    protected $primaryKey = 'job_id';

    public $incrementing = false;

    protected $fillable = ['company_id', 'assigned_to', 'priority', 'openings'];

    protected function casts(): array
    {
        return ['priority' => JobPriority::class];
    }

    /** @return BelongsTo<JobListing, $this> */
    public function job(): BelongsTo
    {
        return $this->belongsTo(JobListing::class);
    }

    /** @return BelongsTo<User, $this> */
    public function recruiter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }
}
