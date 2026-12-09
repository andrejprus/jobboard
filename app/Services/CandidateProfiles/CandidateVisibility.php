<?php

namespace App\Services\CandidateProfiles;

use App\Models\Companies\Company;
use App\Models\Users\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;

final class CandidateVisibility
{
    public static function query(?Company $company): Builder
    {
        $query = User::query()->candidates()->whereNull('users.blocked_at')
            ->whereNotExists(fn (QueryBuilder $reviews) => $reviews->selectRaw('1')
                ->from('candidate_profile_reviews')->whereColumn('user_id', 'users.id')->where('hidden', true))
            ->whereDoesntHave('settings', fn (Builder $settings) => $settings->where('data->profile_visibility', false));

        if ($company === null) {
            return $query->whereHas('settings', fn (Builder $settings) => $settings->where('data->profile_audience', 'public'));
        }

        return $query->whereDoesntHave('settings', fn (Builder $settings) => $settings
            ->where(fn (Builder $audience) => $audience->where('data->profile_audience', 'private')
                ->when($company->verified_at === null, fn (Builder $unverified) => $unverified->orWhere('data->profile_audience', 'verified')))
            ->orWhereJsonContains('data->hidden_company_ids', (int) $company->id))
            ->where(fn (Builder $audience) => $audience
                ->whereDoesntHave('settings', fn (Builder $settings) => $settings->where('data->profile_audience', 'applied'))
                ->orWhereHas('applications', fn (Builder $applications) => $applications->select('job_id')
                    ->whereHas('job', fn (Builder $job) => $job->where('company_id', $company->id))));
    }

    public static function allows(User $candidate, Company $company): bool
    {
        return self::query($company)->whereKey($candidate->id)->exists();
    }
}
