<?php

namespace App\Services\Settings;

use App\Enums\Settings\ProfileAudience;
use App\Models\Companies\Company;
use App\Models\Settings\UserSetting;
use App\Models\Users\User;
use App\Services\CompanyTeams\CompanyAccess;
use Illuminate\Database\Eloquent\Builder;

final class CandidateVisibility
{
    public const FIELDS = [
        'avatar', 'phone', 'email', 'resume', 'work_history', 'education', 'portfolio', 'salary_expectations', 'job_search_status',
    ];

    private const DEFAULT_PUBLIC_FIELDS = ['avatar', 'work_history', 'education', 'portfolio'];

    /** @return Builder<User> */
    public static function query(?Company $company): Builder
    {
        $query = User::query()->candidates()->whereNull('blocked_at')
            ->whereNull('account_deleted_at')
            ->whereDoesntHave('candidateProfileReview', fn (Builder $reviews) => $reviews->where('hidden', true))
            ->whereDoesntHave('settings', fn (Builder $settings) => $settings->where('data->profile_visibility', false));

        if ($company === null) {
            return $query->whereHas('settings', fn (Builder $settings) => $settings->where('data->profile_audience', ProfileAudience::Public->value));
        }

        return self::withoutHiddenCompany($query, $company)
            ->whereDoesntHave('settings', fn (Builder $settings) => $settings
                ->whereIn('data->profile_audience', $company->verified_at === null ? [ProfileAudience::Private->value, ProfileAudience::LegacyVerified->value, ProfileAudience::VerifiedEmployers->value] : [ProfileAudience::Private->value]))
            ->where(fn (Builder $audience) => $audience
                ->whereDoesntHave('settings', fn (Builder $settings) => $settings->whereIn('data->profile_audience', [ProfileAudience::LegacyApplied->value, ProfileAudience::ApplicationsOnly->value]))
                ->orWhereHas('applications', fn (Builder $applications) => self::relevantApplications($applications, $company)));
    }

    /** @return Builder<User> */
    public static function forCandidate(?Company $company, int $id, ?User $viewer): Builder
    {
        $query = self::query($company)->whereKey($id);
        if ($company !== null || ! $viewer?->isEmployer()) {
            return $query;
        }

        $snapshot = UserSetting::query()->where('user_id', $id)->first(['data']);
        if ($snapshot === null) {
            return $query->whereKey([]);
        }
        $hidden = array_filter(array_map(self::legacyCompanyId(...), (array) ($snapshot->data['hidden_company_ids'] ?? [])));
        if ($hidden !== []) {
            $query->whereNotExists(CompanyAccess::companies($viewer)->whereKey($hidden)->select('id'));
        }

        // A concurrent privacy edit invalidates the settings used for this access decision.
        return $query->whereHas('settings', fn (Builder $settings) => $settings->where('data', $snapshot->getRawOriginal('data')));
    }

    private static function legacyCompanyId(mixed $value): int
    {
        if (is_string($value)) {
            return preg_match('/^\s*([+-]?\d+)/', $value, $match) === 1 ? (int) $match[1] : 0;
        }

        return is_scalar($value) ? (int) $value : 0;
    }

    /**
     * @param  Builder<User>  $query
     * @return Builder<User>
     */
    public static function withoutHiddenCompany(Builder $query, Company $company): Builder
    {
        return $query->whereDoesntHave('settings', fn (Builder $settings) => $settings
            ->whereJsonContains('data->hidden_company_ids', (int) $company->id)
            ->orWhereJsonContains('data->hidden_company_ids', (string) $company->id));
    }

    /**
     * @param  Builder<User>  $query
     * @return Builder<User>
     */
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
        $settings = $candidate->settings->data ?? [];
        $allowed = self::audienceModes($company);
        if ($company !== null && $candidate->getAttribute('privacy_applied')) {
            $allowed[] = ProfileAudience::ApplicationsOnly->value;
        }

        return array_values(array_filter(self::FIELDS, static function (string $field) use ($settings, $allowed, $company): bool {
            $mode = $settings['field_visibility'][$field] ?? ProfileAudience::Inherit->value;
            if ($mode !== ProfileAudience::Inherit->value) {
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

    /**
     * @param  Builder<User>  $query
     * @return Builder<User>
     */
    public static function whereField(Builder $query, string $field, ?Company $company): Builder
    {
        $key = 'data->field_visibility->'.$field;

        return $query->where(function (Builder $visible) use ($key, $field, $company): void {
            $visible->whereHas('settings', fn (Builder $settings) => $settings->whereIn($key, self::audienceModes($company)));
            if ($company !== null) {
                $visible->orWhere(fn (Builder $applied) => $applied
                    ->whereHas('settings', fn (Builder $settings) => $settings->where($key, ProfileAudience::ApplicationsOnly->value))
                    ->whereHas('applications', fn (Builder $applications) => self::relevantApplications($applications, $company)));
            }

            if (in_array($field, self::DEFAULT_PUBLIC_FIELDS, true)
                || ($company !== null && in_array($field, ['phone', 'email', 'salary_expectations', 'resume'], true))) {
                $visible->orWhere(function (Builder $legacy) use ($key, $field): void {
                    $legacy->whereDoesntHave('settings', fn (Builder $settings) => $settings->whereNotNull($key)->where($key, '!=', ProfileAudience::Inherit->value));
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
        return $company?->verified_at !== null ? [ProfileAudience::Public->value, ProfileAudience::VerifiedEmployers->value] : [ProfileAudience::Public->value];
    }

    public static function allows(User $candidate, Company $company, ?string $field = null): bool
    {
        $query = self::query($company)->whereKey($candidate->id);

        return ($field === null ? $query : self::whereField($query, $field, $company))->exists();
    }
}
