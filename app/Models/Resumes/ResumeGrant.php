<?php

namespace App\Models\Resumes;

use App\Models\Companies\Company;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Query\Builder as QueryBuilder;

class ResumeGrant extends Model
{
    protected $table = 'candidate_resume_grants';

    protected $fillable = ['resume_version_id', 'company_id'];

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function version(): BelongsTo
    {
        return $this->belongsTo(ResumeVersion::class, 'resume_version_id');
    }

    public function scopeAvailableTo(Builder $query, Company $company): void
    {
        $query->where('company_id', $company->id)->whereHas('version.resume', fn (Builder $resume) => $resume
            ->whereIn('visibility', Resume::DISCOVERABLE)->whereHas('owner', fn (Builder $owner) => $owner
                ->candidates()->whereNull('blocked_at')->whereDoesntHave('settings', fn (Builder $settings) => $settings
                    ->whereJsonContains('data->hidden_company_ids', (int) $company->id))
                ->whereNotExists(fn (QueryBuilder $reviews) => $reviews->selectRaw('1')->from('candidate_profile_reviews')
                    ->whereColumn('user_id', 'users.id')->where('hidden', true))));
    }
}
