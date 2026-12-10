<?php

namespace App\Models\Applications;

use App\Enums\Applications\ApplicationStatus;
use App\Models\Jobs\JobListing;
use App\Models\Resumes\ResumeVersion;
use App\Models\Users\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class Application extends Model
{
    use HasFactory;

    protected $guarded = ['id'];

    protected $hidden = ['resume_path', 'cover_letter_document'];

    protected function casts(): array
    {
        return [
            'status' => ApplicationStatus::class,
            'public_status' => ApplicationStatus::class,
            'withdrawn_at' => 'datetime',
            'screening_answers' => 'array',
            'cover_letter_document' => 'array',
        ];
    }

    public function recruitmentStatus(): ApplicationStatus
    {
        return $this->public_status ?? $this->status;
    }

    public function scopeHiredOrPreviouslyHired(Builder $query): void
    {
        $query->where(fn (Builder $applications) => $applications
            ->where('applications.status', ApplicationStatus::Hired)
            ->when(Schema::hasTable('recruitment_stage_transitions'), fn (Builder $withHistory) => $withHistory->orWhereIn(
                'applications.id',
                DB::table('recruitment_stage_transitions')->where('public_status', ApplicationStatus::Hired)->select('application_id'),
            )));
    }

    public function job(): BelongsTo
    {
        return $this->belongsTo(JobListing::class, 'job_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<ResumeVersion, $this> */
    public function resumeVersion(): BelongsTo
    {
        return $this->belongsTo(ResumeVersion::class);
    }
}
