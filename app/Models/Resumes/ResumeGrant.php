<?php

namespace App\Models\Resumes;

use App\Enums\Resumes\ResumeVisibility;
use App\Models\Companies\Company;
use App\Models\Users\User;
use App\Services\Settings\CandidateVisibility;
use Database\Factories\Resumes\ResumeGrantFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Query\Builder as QueryBuilder;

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

    public function scopeAvailableTo(Builder $query, Company $company, ?int $candidate = null): void
    {
        $owners = User::query()->selectRaw('1')->candidates()->whereNull('blocked_at')->whereNull('account_deleted_at')
            ->whereColumn('users.id', 'candidate_resumes.user_id')
            ->whereNotExists(fn (QueryBuilder $reviews) => $reviews->selectRaw('1')->from('candidate_profile_reviews')
                ->whereColumn('user_id', 'users.id')->where('hidden', true));
        CandidateVisibility::whereField(CandidateVisibility::withoutHiddenCompany($owners, $company), 'resume', $company);

        $query->where('company_id', $company->id)->whereHas('version.resume', fn (Builder $resume) => $resume
            ->when($candidate !== null, fn (Builder $resume) => $resume->where('user_id', $candidate))
            ->whereIn('visibility', ResumeVisibility::shareableCases())->whereExists($owners));
    }
}
