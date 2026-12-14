<?php

namespace App\Actions\Companies;

use App\Enums\Companies\CompanyStatus;
use App\Exceptions\ApiProblem;
use App\Models\Companies\Company;
use App\Models\Companies\CompanyProfile;
use App\Models\Users\User;
use App\Rules\Companies\CompanyJurisdiction;
use App\Rules\Companies\CompanyManagementRules;
use App\Services\Audit\AuditLogger;
use App\Services\Geography\CompanyLocation;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use SanderMuller\FluentValidation\RuleSet;

final readonly class ReplaceAdminCompany
{
    public function __construct(private AuthorizeBusinessWrite $writes, private UpdateCompany $update, private AuditLogger $audit, private SaveCompanyManagement $management) {}

    public function handle(User $actor, Company $company, array $input): void
    {
        DB::transaction(function () use ($actor, $company, $input): void {
            $this->writes->handle($actor, 'admin.companies');
            $current = Company::query()->where('user_id', $company->user_id)->lockForUpdate()->findOrFail($company->id);
            ApiProblem::when($current->company_status === CompanyStatus::Archived, 409, 'api_errors.conflict');
            ApiProblem::when(isset($input['profile_revision']) && (int) $input['profile_revision'] !== $current->profile_revision,
                409, 'company_admin.profile_conflict');

            $fields = Arr::only($input, ['name', 'description', 'website', 'logo']);
            $changed = $current->fill($fields)->getDirty();
            if ($changed !== []) {
                $current = ($this->update)($current, $fields);
            }
            $profile = $this->saveProfile($current, $input);
            $collections = Arr::only($input, CompanyManagementRules::COLLECTIONS);
            if ($collections !== []) {
                $this->management->saveCollections($current, $collections);
            }
            $keys = array_keys($changed + $profile + $collections);
            if ($keys !== []) {
                $current->increment('profile_revision');
                $this->audit->record('company.updated', $current, ['fields' => $keys]);
            }
        }, attempts: 3);
    }

    private function saveProfile(Company $company, array $input): array
    {
        $fields = Arr::only($input, [...CompanyProfile::FIELDS, ...CompanyProfile::DOCUMENT_FIELDS]);
        if ($fields === []) {
            return [];
        }

        $profile = $company->publicProfile()->firstOrNew();
        if (! $profile->exists && $fields === ['description_document' => null]) {
            return [];
        }

        $fields = CompanyLocation::merge($profile, $fields);
        if (array_key_exists('country_code', $fields) && $fields['country_code'] !== $profile->country_code
            && ! isset($fields['registration_country_id']) && $profile->registration_country_id === null) {
            $rules = CompanyJurisdiction::rules($fields['country_code']);
            RuleSet::from($rules)->validate(array_replace($profile->only(array_keys($rules)), Arr::only($fields, array_keys($rules))));
        }
        // Parent company references must stay within the owner's accessible companies.
        $profile->fill($this->management->normalize($company, $profile, $company->user, $fields));
        $changed = Arr::except($profile->getDirty(), 'company_id');
        if ($changed !== []) {
            $profile->save();
        }

        return $changed;
    }
}
