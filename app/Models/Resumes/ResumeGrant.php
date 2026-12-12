<?php

namespace App\Models\Resumes;

use App\Enums\Resumes\ResumeVisibility;
use App\Models\Companies\Company;
use App\Services\Settings\CandidateVisibility;
use Database\Factories\Resumes\ResumeGrantFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ResumeGrant extends Model
{
    /** @use HasFactory<ResumeGrantFactory> */
    use HasFactory;

    protected $table = 'candidate_resume_grants';

    protected $fillable = ['resume_version_id', 'company_id'];

    /** @return BelongsTo<Company, $this> */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /** @return BelongsTo<ResumeVersion, $this> */
    public function version(): BelongsTo
    {
        return $this->belongsTo(ResumeVersion::class, 'resume_version_id');
    }

    /** @param Builder<self> $query */
    public function scopeAvailableTo(Builder $query, Company $company, ?int $candidate = null): void
    {
        $query->where('company_id', $company->id)->whereHas('version.resume', fn (Builder $resume) => $resume
            ->when($candidate !== null, fn (Builder $resume) => $resume->where('user_id', $candidate))
            ->whereIn('visibility', ResumeVisibility::shareableCases())
            ->whereHas('owner', function (Builder $owners) use ($company): void {
                $owners->candidates()->whereNull('blocked_at')->whereNull('account_deleted_at')
                    ->whereDoesntHave('candidateProfileReview', fn (Builder $reviews) => $reviews->where('hidden', true));
                CandidateVisibility::whereField(CandidateVisibility::withoutHiddenCompany($owners, $company), 'resume', $company);
            }));
    }
}
