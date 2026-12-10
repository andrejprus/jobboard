<?php

namespace App\Services\Settings;

use App\Models\Companies\Company;
use App\Models\Users\User;
use App\Services\CompanyTeams\CompanyAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;

final class CandidateVisibility
{
    public const MODES = ['public', 'verified_employers', 'applications_only', 'private'];

    public const LEGACY_MODES = ['employers', 'verified', 'applied'];

    public const FIELDS = [
        'avatar', 'phone', 'email', 'resume', 'work_history', 'education', 'portfolio', 'salary_expectations', 'job_search_status',
    ];

    private const DEFAULT_PUBLIC_FIELDS = ['avatar', 'work_history', 'education', 'portfolio'];

    public static function query(?Company $company, ?User $viewer = null): Builder
    {
        $query = User::query()->candidates()->whereNull('users.blocked_at')
            ->whereNull('users.account_deleted_at')
            ->whereNotExists(fn (QueryBuilder $reviews) => $reviews->selectRaw('1')
                ->from('candidate_profile_reviews')->whereColumn('user_id', 'users.id')->where('hidden', true))
            ->whereDoesntHave('settings', fn (Builder $settings) => $settings->where('data->profile_visibility', false));

        if ($company === null) {
            $query->whereHas('settings', fn (Builder $settings) => $settings->where('data->profile_audience', 'public'));
            if ($viewer?->isEmployer()) {
                $query->whereDoesntHave('settings',
                    fn (Builder $settings) => $settings->whereExists(fn (QueryBuilder $hidden) => $hidden
                        ->selectRaw('1')->fromRaw("json_each(user_settings.data, '$.hidden_company_ids') as hidden")
                        ->whereIn($hidden->raw('CAST(hidden.value AS INTEGER)'), CompanyAccess::companies($viewer)->select('companies.id'))));
            }

            return $query;
        }

        return self::withoutHiddenCompany($query, $company)
            ->whereDoesntHave('settings', fn (Builder $settings) => $settings
                ->whereIn('data->profile_audience', $company->verified_at === null ? ['private', 'verified', 'verified_employers'] : ['private']))
            ->where(fn (Builder $audience) => $audience
                ->whereDoesntHave('settings', fn (Builder $settings) => $settings->whereIn('data->profile_audience', ['applied', 'applications_only']))
                ->orWhereHas('applications', fn (Builder $applications) => self::relevantApplications($applications, $company)));
    }

    public static function withoutHiddenCompany(Builder $query, Company $company): Builder
    {
        return $query->whereDoesntHave('settings', fn (Builder $settings) => $settings
            ->whereJsonContains('data->hidden_company_ids', (int) $company->id)
            ->orWhereJsonContains('data->hidden_company_ids', (string) $company->id));
    }

    public static function withApplicationContext(Builder $query, Company $company): Builder
    {
        return $query->withExists(['applications as privacy_applied' => fn (Builder $applications) => self::relevantApplications($applications, $company)]);
    }

    private static function relevantApplications(Builder $applications, Company $company): Builder
    {
        return $applications->whereNull('withdrawn_at')->whereIn('job_id', $company->jobs()->select('id'));
    }

    /** @return list<string> */
    public static function fieldsFor(User $candidate, ?Company $company): array
    {
        $settings = $candidate->settings?->data ?? [];
        $allowed = self::audienceModes($company);
        if ($company !== null && $candidate->getAttribute('privacy_applied')) {
            $allowed[] = 'applications_only';
        }

        return array_values(array_filter(self::FIELDS, static function (string $field) use ($settings, $allowed, $company): bool {
            $mode = $settings['field_visibility'][$field] ?? 'inherit';
            if ($mode !== 'inherit') {
                return in_array($mode, $allowed, true);
            }

            return match ($field) {
                'phone' => $company !== null && in_array('phone', (array) ($settings['visible_contacts'] ?? []), true),
                'email' => $company !== null && (bool) ($settings['show_contact_to_employers'] ?? false),
                'work_history' => (bool) ($settings['show_work_history'] ?? true),
                'salary_expectations', 'resume' => $company !== null,
                'job_search_status' => false,
                default => true,
            };
        }));
    }

    public static function whereField(Builder $query, string $field, ?Company $company): Builder
    {
        $key = 'data->field_visibility->'.$field;

        return $query->where(function (Builder $visible) use ($key, $field, $company): void {
            $visible->whereHas('settings', fn (Builder $settings) => $settings->whereIn($key, self::audienceModes($company)));
            if ($company !== null) {
                $visible->orWhere(fn (Builder $applied) => $applied
                    ->whereHas('settings', fn (Builder $settings) => $settings->where($key, 'applications_only'))
                    ->whereHas('applications', fn (Builder $applications) => self::relevantApplications($applications, $company)));
            }

            if (in_array($field, self::DEFAULT_PUBLIC_FIELDS, true)
                || ($company !== null && in_array($field, ['phone', 'email', 'salary_expectations', 'resume'], true))) {
                $visible->orWhere(function (Builder $legacy) use ($key, $field): void {
                    $legacy->whereDoesntHave('settings', fn (Builder $settings) => $settings->whereNotNull($key)->where($key, '!=', 'inherit'));
                    match ($field) {
                        'phone' => $legacy->whereHas('settings', fn (Builder $settings) => $settings->whereJsonContains('data->visible_contacts', 'phone')),
                        'email' => $legacy->whereHas('settings', fn (Builder $settings) => $settings->where('data->show_contact_to_employers', true)),
                        'work_history' => $legacy->whereDoesntHave('settings', fn (Builder $settings) => $settings->where('data->show_work_history', false)),
                        default => null,
                    };
                });
            }
        });
    }

    /** @return list<string> */
    private static function audienceModes(?Company $company): array
    {
        return $company?->verified_at !== null ? ['public', 'verified_employers'] : ['public'];
    }

    public static function allows(User $candidate, Company $company, ?string $field = null): bool
    {
        $query = self::query($company)->whereKey($candidate->id);

        return ($field === null ? $query : self::whereField($query, $field, $company))->exists();
    }
}
