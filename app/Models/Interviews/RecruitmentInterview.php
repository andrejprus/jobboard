<?php

namespace App\Models\Interviews;

use App\Models\Media\Concerns\HasRecruitmentDocuments;
use App\Enums\Interviews\InterviewFormat;
use App\Enums\Interviews\InterviewStatus;
use App\Models\Applications\Application;
use App\Models\Companies\Company;
use App\Models\Users\User;
use Database\Factories\Interviews\RecruitmentInterviewFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * @property InterviewStatus $status
 * @property InterviewFormat $format
 * @property \Illuminate\Support\Carbon $starts_at
 * @property \Illuminate\Support\Carbon $ends_at
 * @property \Illuminate\Support\Carbon|null $proposed_at
 * @property-read bool $avatar_visible
 */
class RecruitmentInterview extends Model
{
    use HasRecruitmentDocuments;
    /** @use HasFactory<RecruitmentInterviewFactory> */
    use HasFactory;

    protected $fillable = [
        'application_id', 'company_id', 'organizer_id', 'starts_at', 'ends_at', 'proposed_at',
        'timezone', 'format', 'location', 'contact', 'instructions', 'instructions_document', 'status',
        'title', 'description', 'candidate_message',
    ];

    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime', 'ends_at' => 'datetime', 'proposed_at' => 'datetime',
            'instructions_document' => 'array',
            'status' => InterviewStatus::class, 'format' => InterviewFormat::class,
        ];
    }

    public function scopeForHiringMetrics(Builder $query): void
    {
        $query->whereNotIn((new RecruitmentInterview)->qualifyColumn('status'), [InterviewStatus::Cancelled, InterviewStatus::Declined]);
    }

    /** @return BelongsTo<Application, $this> */
    public function application(): BelongsTo
    {
        return $this->belongsTo(Application::class);
    }

    /** @return BelongsTo<Company, $this> */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /** @return BelongsTo<User, $this> */
    public function organizer(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<self, $this> */
    public function ownInterview(): BelongsTo
    {
        return $this->belongsTo(self::class, $this->getKeyName());
    }

    /** @return BelongsToMany<User, $this> */
    public function interviewers(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'recruitment_interview_participants', 'interview_id', 'user_id');
    }
}
