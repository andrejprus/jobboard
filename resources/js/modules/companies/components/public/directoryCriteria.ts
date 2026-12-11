export const textFields = ['q', 'size', 'size_group', 'company_type', 'work_mode', 'job_work_mode', 'schedule_type',
    'contract_type', 'salary_policy', 'salary_currency', 'salary_period', 'salary_tax_type', 'salary_min', 'salary_max'] as const;
export const numberFields = ['region_id', 'industry_id', 'ownership_type_id', 'employees_min', 'employees_max',
    'founded_from', 'founded_to', 'jobs_min', 'category_id', 'subcategory_id', 'profession_id', 'specialization_id', 'job_type_id'] as const;
export const booleanFields = ['verified', 'has_jobs', 'headquarters_only', 'has_branches', 'international_offices', 'public_salary',
    'internships_available', 'apprenticeships_available', 'junior_positions_available', 'mentorship_available',
    'internal_training_available', 'international_transfer_available'] as const;

export const references = {
    industry_ids: 'industries',
    business_model_ids: 'business_models',
    benefit_ids: 'benefits',
    technology_ids: 'technologies',
    culture_ids: 'culture_attributes',
    facility_ids: 'workplace_facilities',
    certification_ids: 'company_certification_types',
} as const;

export const sortKeys = ['relevance', 'company_name', 'newest_companies', 'oldest_companies',
    'active_jobs_count', 'employees_count', 'recently_updated'] as const;

export type CompanyDirectorySelection =
    Partial<Record<typeof textFields[number], string>> &
    Partial<Record<typeof numberFields[number], number | null>> &
    Partial<Record<typeof booleanFields[number], boolean>> &
    Partial<Record<keyof typeof references | 'city_ids', number[]>> &
    { country_code?: string | null; language_codes?: string[]; sort?: typeof sortKeys[number] };

export function positiveInt(value: unknown): number | undefined {
    if (typeof value !== 'string' || !/^\d+$/u.test(value)) return;
    const number = Number(value);
    return Number.isSafeInteger(number) && number > 0 ? number : undefined;
}

export function selectedFilters(selection: CompanyDirectorySelection): CompanyDirectorySelection {
    return Object.fromEntries(Object.entries(selection).filter(([field, value]) => {
        return !(value == null || value === false || (typeof value === 'string' && !value.trim()) ||
            (Array.isArray(value) && !value.length) || (field === 'sort' && value === 'relevance'));
    }));
}

export function toQuery(selection: CompanyDirectorySelection, page = 1): Record<string, string> {
    const query: Record<string, string> = {};
    for (const [field, value] of Object.entries(selectedFilters(selection))) {
        query[field] = value === true ? '1' : Array.isArray(value) ? value.join(',') : String(value).trim();
    }
    if (page > 1) query.page = String(page);
    return query;
}

export function fromQuery(query: Record<string, unknown>): CompanyDirectorySelection {
    const selection: CompanyDirectorySelection = {};
    for (const name of textFields) {
        const value = query[name];
        if (typeof value === 'string') selection[name] = value;
    }
    for (const name of numberFields) {
        const value = positiveInt(query[name]);
        if (value !== undefined) selection[name] = value;
    }
    for (const name of booleanFields) {
        if (query[name] === '1') selection[name] = true;
    }
    for (const name of [...Object.keys(references) as Array<keyof typeof references>, 'city_ids'] as const) {
        const value = query[name];
        if (typeof value === 'string') selection[name] = [...new Set(value.split(',').map(positiveInt).filter((id) => id !== undefined))];
    }
    const countries = query.country_code;
    if (typeof countries === 'string') selection.country_code = countries.toUpperCase();
    const languages = query.language_codes;
    if (typeof languages === 'string') selection.language_codes = [...new Set(languages.split(',').filter(Boolean))];
    const sort = sortKeys.find((name) => name === query.sort);
    if (sort) selection.sort = sort;
    return selection;
}
