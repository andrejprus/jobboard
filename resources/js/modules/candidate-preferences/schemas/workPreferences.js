import { JobSearchStatus, RemoteWorkPreference, SalaryPeriod, SalaryTaxType } from '@/generated/enums';

export const fieldDefaults = {
    desired_job_title: null,
    desired_categories: [],
    desired_subcategory_codes: [],
    desired_profession_codes: [],
    preferred_industries: [],
    preferred_countries: [],
    preferred_regions: [],
    preferred_cities: [],
    search_radius: null,
    search_origin: null,
    preferred_employment_types: [],
    preferred_work_modes: [],
    preferred_contract_types: [],
    preferred_schedule: null,
    expected_salary_min: null,
    expected_salary_max: null,
    expected_salary_currency: null,
    expected_salary_period: null,
    expected_salary_tax_type: null,
    availability_date: null,
    notice_period: null,
    willing_to_relocate: null,
    willing_to_travel: null,
    remote_work_preference: null,
    job_search_status: null,
};

export const references = {
    desired_categories: { kind: 'categories' },
    preferred_industries: { kind: 'industries' },
    preferred_employment_types: { kind: 'employment_types' },
    preferred_work_modes: { kind: 'work_formats', valueKey: 'code' },
    preferred_contract_types: { kind: 'contract_types', valueKey: 'code' },
    expected_salary_currency: { kind: 'currencies', valueKey: 'code', upper: true },
};

export const salaryTaxTypes = [
    { value: SalaryTaxType.Gross, labelKey: 'candidate.preferences.gross' },
    { value: SalaryTaxType.Net, labelKey: 'candidate.preferences.net' },
];
export const willingness = [{ value: true, labelKey: 'jobs.ui.yes' }, { value: false, labelKey: 'jobs.ui.no' }];

export const remotePreferences = [
    { value: RemoteWorkPreference.Preferred, labelKey: 'candidate.preferences.preferRemote' },
    { value: RemoteWorkPreference.Required, labelKey: 'candidate.preferences.stronglyPreferRemote' },
    { value: RemoteWorkPreference.NotPreferred, labelKey: 'candidate.preferences.preferOnsite' },
];

export const searchStatusKeys = {
    [JobSearchStatus.ActiveSearch]: 'candidate.preferences.activelyLooking',
    [JobSearchStatus.OpenToOffers]: 'candidate.preferences.openToOffers',
    [JobSearchStatus.TemporarilyUnavailable]: 'candidate.preferences.temporarilyUnavailable',
    [JobSearchStatus.NotInterested]: 'candidate.preferences.notLooking',
};
export const salaryPeriodKeys = Object.fromEntries(Object.values(SalaryPeriod)
    .map(value => [value, `jobs.search.salary_period.${value}`]));
