<?php

namespace App\Queries\Jobs;

use App\Enums\Jobs\ApplicationMethod;
use App\Enums\Jobs\JobWorkMode;
use App\Enums\Jobs\SalaryPeriod;
use App\Enums\Jobs\SalaryTaxType;
use App\Models\Companies\Company;
use App\Models\Companies\CompanyOffice;
use App\Models\CompanyTeams\CompanyMember;
use App\Services\CompanyTeams\CompanyAccess;
use Illuminate\Support\Collection;

final class CompanyJobDefaults
{
    /** @param array<string, Collection> $references */
    public function read(Company $company, array $references, ?int $officePage = null, ?int $office = null): array
    {
        $settings = $company->publicProfile()->value('settings') ?? [];
        $query = $company->offices()->where('is_active', true)
            ->with(['country:id,code', 'city:id,name'])
            ->orderByDesc('is_headquarters')->orderBy('name')->orderBy('id');
        $page = (clone $query)->simplePaginate(100, page: $officePage ?? 1);
        $offices = $page->getCollection();
        if ($officePage === 1 && $office && ! $offices->contains('id', $office)) {
            $current = $query->find($office);
            if ($current) {
                $offices->push($current);
            }
        }
        $selected = $offices->firstWhere('id', $settings['default_job_location'] ?? null);
        $employment = $references['employment_types']->firstWhere('registry_id', $settings['default_employment_type'] ?? null);
        $contract = $references['contract_types']->firstWhere('code', $settings['default_contract_type'] ?? null);
        $currency = $references['currencies']->firstWhere('code', $settings['default_currency'] ?? null);
        $locale = $references['languages']->firstWhere('code', $settings['default_locale'] ?? null);
        $method = ApplicationMethod::tryFrom($settings['default_application_method'] ?? '');
        $mode = JobWorkMode::tryFrom($settings['default_work_mode'] ?? '')?->referenceCode();
        $format = $references['work_formats']->firstWhere('code', $mode);
        $recruiter = $this->recruiter($company, $settings['default_recruiter'] ?? null);

        return [
            'company_offices' => $offices->map($this->office(...)),
            'more_offices' => $officePage !== null && $page->hasMorePages(),
            'company_defaults' => array_filter([
                'company_office_id' => $selected?->id,
                'location' => $selected?->is_public ? $this->office($selected)['location'] : null,
                'job_type_id' => $employment['id'] ?? null,
                'work_format' => $format['code'] ?? null,
                'language' => $locale['code'] ?? null,
                'recruiter_id' => $recruiter,
                'expires_on' => empty($settings['default_job_publication_duration'])
                    ? null : now()->addDays((int) $settings['default_job_publication_duration'])->toDateString(),
                'salary' => array_filter([
                    'currency' => $currency['code'] ?? null,
                    'period' => SalaryPeriod::tryFrom($settings['default_salary_period'] ?? '')?->value,
                    'basis' => SalaryTaxType::tryFrom($settings['default_salary_tax_type'] ?? '')?->value,
                ]),
                'conditions' => $contract ? ['contract_type' => $contract['code']] : null,
                'application' => $method ? ['method' => $method->value] : null,
            ], static fn ($value) => $value !== null),
        ];
    }

    private function office(CompanyOffice $office): array
    {
        return [
            'id' => $office->id, 'name' => $office->name,
            'location' => $office->is_public ? [
                'country' => $office->country?->code, 'region_id' => $office->region_id,
                'city_id' => $office->city_id, 'city_name' => $office->city?->name,
                'address' => trim(implode(' ', array_filter([$office->street, $office->building_number]))),
                'postal_code' => $office->postal_code, 'latitude' => $office->latitude, 'longitude' => $office->longitude,
            ] : null,
        ];
    }

    private function recruiter(Company $company, ?int $membership): ?int
    {
        if ($membership === null) {
            return null;
        }
        $user = CompanyMember::query()->where('company_id', $company->id)->where('active', true)
            ->whereKey($membership)->value('user_id');

        return $user === null ? null : CompanyAccess::eligibleStaff($company, null, CompanyAccess::APPLICATIONS_MANAGE)
            ->whereKey($user)->value('id');
    }
}
