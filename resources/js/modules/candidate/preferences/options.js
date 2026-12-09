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
    preferred_countries: { kind: 'countries', valueKey: 'code', upper: true },
    preferred_regions: { kind: 'regions' },
    preferred_cities: { kind: 'cities' },
    preferred_employment_types: { kind: 'employment_types' },
    preferred_work_modes: { kind: 'work_formats', valueKey: 'code' },
    preferred_contract_types: { kind: 'contract_types', valueKey: 'code' },
    expected_salary_currency: { kind: 'currencies', valueKey: 'code', upper: true },
};

export const salaryPeriods = [
    { value: 'hourly', label: 'Per hour' },
    { value: 'daily', label: 'Per day' },
    { value: 'weekly', label: 'Per week' },
    { value: 'monthly', label: 'Per month' },
    { value: 'yearly', label: 'Per year' },
];

export const salaryTaxTypes = [{ value: 'gross', label: 'Gross (before tax)' }, { value: 'net', label: 'Net (after tax)' }];
export const willingness = [{ value: true, label: 'Yes' }, { value: false, label: 'No' }];

export const remotePreferences = [
    { value: 'preferred', label: 'Prefer remote' },
    { value: 'required', label: 'Strongly prefer remote' },
    { value: 'not_preferred', label: 'Prefer on-site or hybrid' },
];

export const searchStatuses = [
    { value: 'active_search', label: 'Actively looking' },
    { value: 'open_to_offers', label: 'Open to offers' },
    { value: 'temporarily_unavailable', label: 'Temporarily unavailable' },
    { value: 'not_interested', label: 'Not looking at the moment' },
];
