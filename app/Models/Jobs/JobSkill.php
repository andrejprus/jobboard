<?php

namespace App\Models\Jobs;

use App\Models\Skills\Skill;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A single skill on a vacancy. Priority is projected from the employer's form. */
final class JobSkill extends Model
{
    protected $table = 'job_skill';

    public $timestamps = false;

    protected function casts(): array
    {
        return ['required' => 'boolean'];
    }

    /** @return BelongsTo<JobListing, $this> */
    public function job(): BelongsTo
    {
        return $this->belongsTo(JobListing::class, 'job_listing_id');
    }

    /** @return BelongsTo<Skill, $this> */
    public function skill(): BelongsTo
    {
        return $this->belongsTo(Skill::class);
    }
}
