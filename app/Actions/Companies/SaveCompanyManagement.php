<?php

namespace App\Actions\Companies;

use App\Enums\Companies\CompanyLocationType;
use App\Enums\Companies\CompanySize;
use App\Enums\Companies\CompanyVerificationStatus;
use App\Models\Companies\Company;
use App\Models\Companies\CompanyCatalogSelection;
use App\Models\Companies\CompanyCertification;
use App\Models\Companies\CompanyContact;
use App\Models\Companies\CompanyHiringStage;
use App\Models\Companies\CompanyOffice;
use App\Models\Companies\CompanyProfile;
use App\Models\Companies\CompanySocialLink;
use App\Models\Geography\Country;
use App\Models\Geography\Region;
use App\Models\JobCategories\ReferenceEntry;
use App\Models\Jobs\JobFormDepartment;
use App\Models\Localization\ManagedLocale;
use App\Models\Users\User;
use App\Rules\Companies\CompanyJurisdiction;
use App\Rules\Companies\CompanyManagementRules;
use App\Rules\Geography\ValidLocationHierarchy;
use App\Services\CompanyTeams\CompanyAccess;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;
use SanderMuller\FluentValidation\RuleSet;

final class SaveCompanyManagement
{
    /** Prepare the canonical profile values before the caller persists its transaction. */
    public function normalize(Company $company, CompanyProfile $profile, User $actor, array $fields): array
    {
        $legal = ['registration_country_id', 'legal_form_id'];
        if (array_intersect_key($fields, array_flip($legal)) !== []) {
            $merged = array_replace($profile->only($legal), Arr::only($fields, $legal));
            if (isset($merged['legal_form_id']) && (! isset($merged['registration_country_id']) || ! ReferenceEntry::query()
                ->whereKey($merged['legal_form_id'])->where('kind', 'legal_forms')->where('active', true)
                ->where('country_id', $merged['registration_country_id'])->exists())) {
                throw ValidationException::withMessages(['legal_form_id' => __('validation.exists', ['attribute' => __('validation.attributes.legal_form_id')])]);
            }
        }
        if (array_key_exists('registration_country_id', $fields) || array_key_exists('legal_postal_code', $fields)) {
            $countryId = array_key_exists('registration_country_id', $fields) ? $fields['registration_country_id'] : $profile->registration_country_id;
            $country = $countryId === null ? null : Country::query()->whereKey($countryId)->value('code');
            $legalRules = Arr::only(CompanyJurisdiction::rules($country), ['registration_number', 'vat_number']);
            $legalRules['legal_postal_code'] = CompanyJurisdiction::postalCode($country);
            $attributes = array_keys($legalRules);
            RuleSet::from($legalRules)->validate(array_replace($profile->only($attributes), Arr::only($fields, $attributes)));
        }
        if (isset($fields['parent_company_id']) && ((int) $fields['parent_company_id'] === $company->getKey()
            || ! CompanyAccess::companies($actor)->whereKey($fields['parent_company_id'])->exists())) {
            throw ValidationException::withMessages(['parent_company_id' => __('validation.exists', ['attribute' => __('validation.attributes.parent_company_id')])]);
        }
        if (array_key_exists('employee_count', $fields) || array_key_exists('size', $fields)) {
            $count = array_key_exists('employee_count', $fields) ? $fields['employee_count'] : $profile->employee_count;
            $range = CompanySize::forEmployees($count === null ? null : (int) $count);
            if ($range !== null) {
                $fields['size'] = $range->value;
            }
        }
        if (array_key_exists('translations', $fields)) {
            $fields['translations'] = $this->translations($fields['translations'], 'translations');
        }
        foreach (['privacy', 'workplace', 'career', 'compensation', 'settings'] as $group) {
            if (isset($fields[$group])) {
                $fields[$group] = array_replace($profile->{$group} ?? [], $fields[$group]);
            }
        }
        if (! empty($fields['workplace']['remote_work_regions'])) {
            $regions = $fields['workplace']['remote_work_regions'];
            $matching = Region::query()->whereKey($regions)->whereIn('country_id', $fields['workplace']['remote_work_countries'] ?? [])->count();
            if ($matching !== count($regions)) {
                $this->invalid('workplace.remote_work_regions');
            }
        }
        foreach ([
            ['career', 'professional_development_budget', 'professional_development_currency'],
            ['career', 'professional_development_budget', 'professional_development_period'],
            ['workplace', 'working_day_start', 'working_day_end'],
        ] as [$group, $input, $required]) {
            if (isset($fields[$group][$input]) && ! isset($fields[$group][$required])) {
                $field = $group.'.'.$required;
                throw ValidationException::withMessages([$field => __('validation.required', ['attribute' => __('validation.attributes.'.$required)])]);
            }
        }

        return $fields;
    }

    /** Replace explicitly supplied collections. Existing row IDs retain their identity. */
    public function saveCollections(Company $company, array $data): void
    {
        foreach (CompanyManagementRules::COLLECTIONS as $field) {
            if (! array_key_exists($field, $data)) {
                continue;
            }

            $relation = $this->relation($company, $field);
            $models = $relation->get();
            $existing = $models->keyBy('id');
            $updates = $this->prepareRows($company, $field, $data[$field]);
            $retained = array_filter(array_column($updates, 'id'));
            foreach ($retained as $id) {
                if (! $existing->has($id)) {
                    $this->invalid($field);
                }
            }

            if (in_array($field, ['departments', 'hiring_stages'], true)) {
                $this->validateTree($field, $updates, $retained);
            }

            try {
                // Rows omitted from a submitted list are removed. A missing list leaves the section alone.
                if ($field === 'offices') {
                    $removed = $existing->keys()->diff($retained);
                    $company->departments()->whereIn('location_id', $removed)->update(['location_id' => null]);
                    $company->jobs()->whereIn('company_office_id', $removed)->update(['company_office_id' => null]);
                    $company->members()->whereIn('location_id', $removed)->update(['location_id' => null]);
                }
                $relation->whereKeyNot($retained)->delete();
                foreach ($updates as $row) {
                    $values = Arr::except($row, ['id']);
                    $current = isset($row['id']) ? $existing->get($row['id']) : null;
                    if ($current instanceof Model) {
                        $current->fill($values);
                        if ($current instanceof CompanyCertification && $current->isDirty([
                            'certification_type_id', 'title', 'issuer', 'credential_number', 'issued_at',
                            'expires_at', 'does_not_expire', 'credential_url', 'document_id',
                        ])) {
                            $current->forceFill(['verification_status' => CompanyVerificationStatus::Unverified]);
                        }
                        $current->save();
                    } else {
                        $this->relation($company, $field)->create($values);
                    }
                }
            } catch (UniqueConstraintViolationException) {
                $this->invalid($field);
            }
        }

        if (array_key_exists('offices', $data)) {
            $profile = $company->publicProfile()->first();
            $settings = $profile->settings ?? [];
            if (isset($settings['default_job_location']) && ! $company->offices()->whereKey($settings['default_job_location'])
                ->where('is_active', true)->exists()) {
                unset($settings['default_job_location']);
                $profile->update(['settings' => $settings]);
            }
        }
    }

    /**
     * @return HasMany<CompanyOffice, Company>|HasMany<JobFormDepartment, Company>|HasMany<CompanyContact, Company>|HasMany<CompanySocialLink, Company>|HasMany<CompanyCatalogSelection, Company>|HasMany<CompanyHiringStage, Company>|HasMany<CompanyCertification, Company>
     */
    private function relation(Company $company, string $field): HasMany
    {
        return match ($field) {
            'offices' => $company->offices(),
            'departments' => $company->departments(),
            'contacts' => $company->contacts(),
            'company_social_links' => $company->socialLinks(),
            'catalog_selections' => $company->catalogSelections(),
            'hiring_stages' => $company->hiringStages(),
            'certifications' => $company->certifications(),
            default => throw new \LogicException($field),
        };
    }

    private function prepareRows(Company $company, string $field, array $rows): array
    {
        if ($field === 'offices') {
            return $this->offices($rows);
        }
        if ($field === 'catalog_selections') {
            return $this->references($rows);
        }
        if ($field === 'contacts') {
            foreach ($rows as $i => $row) {
                $valid = str_ends_with($row['kind'], '_email')
                    ? filter_var($row['value'], FILTER_VALIDATE_EMAIL) !== false
                    : preg_match('/^\+?[0-9 ()-]{5,35}$/D', $row['value']) === 1;
                if (! $valid) {
                    $this->invalid("contacts.$i.value");
                }
            }
        }
        if ($field === 'certifications') {
            $documents = $company->documents()->whereKey(array_column($rows, 'document_id'))->pluck('id')->all();
            foreach ($rows as $index => $row) {
                if (isset($row['document_id']) && ! in_array((int) $row['document_id'], $documents, true)) {
                    $this->invalid("certifications.$index.document_id");
                }
                if (isset($row['expires_at']) && (($row['does_not_expire'] ?? false)
                    || (isset($row['issued_at']) && $row['expires_at'] < $row['issued_at']))) {
                    $this->invalid("certifications.$index.expires_at");
                }
            }
        }
        if ($field === 'departments') {
            $this->validateDepartments($company, $rows);
        }
        if ($field === 'hiring_stages') {
            foreach ($rows as $index => &$row) {
                if (array_key_exists('translations', $row)) {
                    $row['translations'] = $this->translations($row['translations'], "hiring_stages.$index.translations");
                }
            }
        }

        return $rows;
    }

    private function offices(array $rows): array
    {
        $locations = ValidLocationHierarchy::checkSearches(array_map(static fn (array $row) => [
            'country_code' => isset($row['country_id']) ? (int) $row['country_id'] : ($row['country_code'] ?? null),
            'region_id' => $row['region_id'] ?? null,
            'city_id' => $row['city_id'] ?? null,
        ], $rows));
        $headquarters = 0;
        foreach ($rows as $index => &$row) {
            $location = $locations[$index];
            if ($location['errors'] !== []) {
                $errors = [];
                foreach ($location['errors'] as $attribute => $message) {
                    $errors["offices.$index.".($attribute === 'country' ? 'country_code' : $attribute)] = $message;
                }
                throw ValidationException::withMessages($errors);
            }
            if (isset($row['country_id'], $row['country_code']) && strcasecmp($row['country_code'], $location['country']->code ?? '') !== 0) {
                $this->invalid("offices.$index.country_code");
            }
            if ($row['location_type'] === CompanyLocationType::Headquarters->value || ($row['is_headquarters'] ?? false)) {
                $headquarters++;
                $row['location_type'] = CompanyLocationType::Headquarters->value;
                if ($headquarters > 1 || ! (bool) ($row['is_active'] ?? true)) {
                    $this->invalid("offices.$index.is_headquarters");
                }
            }
            $row = [...Arr::except($row, ['country_code']), 'country_id' => $location['country']?->id,
                'region_id' => $location['region']?->id, 'city_id' => $location['city']?->id,
                'is_headquarters' => $row['location_type'] === CompanyLocationType::Headquarters->value,
            ];
        }

        return $rows;
    }

    private function references(array $rows): array
    {
        $entries = ReferenceEntry::query()->whereKey(array_column($rows, 'reference_id'))->where('active', true)
            ->withoutInactiveAncestors()->pluck('kind', 'id');
        foreach ($rows as $index => &$row) {
            if ($entries->get($row['reference_id']) !== $row['kind']) {
                $this->invalid("catalog_selections.$index.reference_id");
            }
            $allowed = match ($row['kind']) {
                'benefits' => ['custom_description', 'amount', 'currency', 'frequency', 'eligibility', 'available_from'],
                'languages' => ['is_primary', 'usage_context', 'description'],
                default => [],
            };
            $row['details'] = Arr::only($row['details'] ?? [], $allowed);
            if (isset($row['details']['amount']) && ! isset($row['details']['currency'])) {
                $this->invalid("catalog_selections.$index.details.currency");
            }
        }

        return $rows;
    }

    private function validateDepartments(Company $company, array $rows): void
    {
        $offices = $company->offices()->whereKey(array_column($rows, 'location_id'))->pluck('id')->all();
        $members = $company->members()->whereKey(array_column($rows, 'manager_id'))->where('active', true)->pluck('id')->all();
        foreach ($rows as $index => $row) {
            if (isset($row['location_id']) && ! in_array((int) $row['location_id'], $offices, true)) {
                $this->invalid("departments.$index.location_id");
            }
            if (isset($row['manager_id']) && ! in_array((int) $row['manager_id'], $members, true)) {
                $this->invalid("departments.$index.manager_id");
            }
        }
    }

    private function validateTree(string $field, array $rows, array $retained): void
    {
        $parents = [];
        foreach ($rows as $index => $row) {
            if (isset($row['parent_id']) && ! in_array((int) $row['parent_id'], array_map(intval(...), $retained), true)) {
                $this->invalid("$field.$index.parent_id");
            }
            if (isset($row['id'])) {
                $parents[(int) $row['id']] = isset($row['parent_id']) ? (int) $row['parent_id'] : null;
            }
        }
        foreach ($rows as $index => $row) {
            $seen = [];
            $parent = $row['parent_id'] ?? null;
            while ($parent !== null) {
                if (isset($seen[$parent])) {
                    $this->invalid("$field.$index.parent_id");
                }
                $seen[$parent] = true;
                $parent = $parents[$parent] ?? null;
            }
        }
    }

    private function translations(?array $values, string $key): ?array
    {
        if ($values === null || $values === []) {
            return $values;
        }
        $localeCodes = array_keys($values);
        $enabled = ManagedLocale::query()->whereKey($localeCodes)->where('active', true)->pluck('code')->all();
        foreach ($localeCodes as $code) {
            if (! in_array($code, $enabled, true)) {
                $this->invalid($key);
            }
        }

        return $values;
    }

    private function invalid(string $field): never
    {
        throw ValidationException::withMessages([$field => __('validation.exists', ['attribute' => $field])]);
    }
}
