export const fieldDefaults = {
    desired_job_title: null,
    desired_categories: [],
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

export const salaryPeriods = [
    { value: 'hourly', labelKey: 'jobs.search.salary_period.hourly' },
    { value: 'daily', labelKey: 'jobs.search.salary_period.daily' },
    { value: 'weekly', labelKey: 'jobs.search.salary_period.weekly' },
    { value: 'monthly', labelKey: 'jobs.search.salary_period.monthly' },
    { value: 'yearly', labelKey: 'jobs.search.salary_period.yearly' },
];

export const salaryTaxTypes = [
    { value: 'gross', labelKey: 'candidate.preferences.gross' },
    { value: 'net', labelKey: 'candidate.preferences.net' },
];
export const willingness = [{ value: true, labelKey: 'jobs.ui.yes' }, { value: false, labelKey: 'jobs.ui.no' }];

export const remotePreferences = [
    { value: 'preferred', labelKey: 'candidate.preferences.preferRemote' },
    { value: 'required', labelKey: 'candidate.preferences.stronglyPreferRemote' },
    { value: 'not_preferred', labelKey: 'candidate.preferences.preferOnsite' },
];

export const searchStatuses = [
    { value: 'active_search', labelKey: 'candidate.preferences.activelyLooking' },
    { value: 'open_to_offers', labelKey: 'candidate.preferences.openToOffers' },
    { value: 'temporarily_unavailable', labelKey: 'candidate.preferences.temporarilyUnavailable' },
    { value: 'not_interested', labelKey: 'candidate.preferences.notLooking' },
];
