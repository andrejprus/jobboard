import { JobSearchSort, SalaryPeriod } from '@/generated/enums';
import type { LocationQuery, LocationQueryRaw } from 'vue-router';

export const jobSearchFiltersId = 'job-search-filters';
export const jobSearchFilterFormId = 'job-search-filter-form';

export const scalarFilters = [
    'q', 'profession_id', 'category_id', 'subcategory_id', 'specialization_id', 'company_id',
    'category_key', 'subcategory_code', 'profession_code',
    'country_code', 'region_id', 'city_id', 'radius_km', 'country', 'city', 'location',
    'employment_type', 'work_mode', 'salary_min', 'salary_max', 'salary_currency', 'salary_period',
    'experience_level', 'education_level', 'published_within', 'schedule_type', 'contract_type',
] as const;
export const taxonomyFields = [
    { field: 'category_ids', primary: 'category_id', kind: 'categories', alias: 'category_key' },
    { field: 'subcategory_ids', primary: 'subcategory_id', kind: 'subcategories', alias: 'subcategory_code' },
    { field: 'profession_ids', primary: 'profession_id', kind: 'professions', alias: 'profession_code' },
] as const;
export const listFilters = ['skills', 'languages', 'benefits', 'certifications', ...taxonomyFields.map(({ field }) => field)] as const;
export const flagFilters = ['has_salary', 'verified_company', 'no_experience', 'internship', 'relocation', 'visa_sponsorship', 'only_new', 'business_travel_required'] as const;
export const sortOptions = Object.values(JobSearchSort);
export const defaultSalarySearch = { salary_currency: 'EUR', salary_period: 'reported' } as const;
export const payPeriods = [defaultSalarySearch.salary_period, ...Object.values(SalaryPeriod)];

export type ScalarFilter = typeof scalarFilters[number];
export type ListFilter = typeof listFilters[number];
export type FlagFilter = typeof flagFilters[number];
export type FilterKey = ScalarFilter | ListFilter | FlagFilter;
export type SearchSort = JobSearchSort;
export type SearchFilters = Partial<Record<ScalarFilter, string> & Record<ListFilter, string[]> & Record<FlagFilter, '1'>>;
export type SearchSelection = SearchFilters & { sort?: SearchSort };
export type SearchParams = SearchSelection & { page: number };
export type FilterLabels = Partial<Record<`${ScalarFilter | ListFilter}:${string}`, string>>;

export function activeFilterLabels(selection: SearchSelection, resolved: FilterLabels, previous: FilterLabels): FilterLabels {
    const labels: FilterLabels = {};
    for (const field of [...scalarFilters, ...listFilters]) {
        const values = selection[field];
        for (const value of Array.isArray(values) ? values : values ? [values] : []) {
            const key = `${field}:${value}` as const;
            const label = resolved[key] ?? previous[key];
            if (label) labels[key] = label;
        }
    }
    return labels;
}

export function hasFilters(selection: SearchSelection): boolean {
    return [...scalarFilters, ...flagFilters].some((field) => Boolean(selection[field]))
        || listFilters.some((field) => Boolean(selection[field]?.length));
}

export const fieldLabels: Record<FilterKey, string> = {
    q: 'common.fields.search', profession_id: 'candidate.search.profession', category_id: 'common.ui.category',
    specialization_id: 'jobForm.taxonomy.specialization',
    category_ids: 'admin.references.kinds.categories', subcategory_ids: 'admin.references.kinds.subcategories',
    profession_ids: 'admin.references.kinds.professions', category_key: 'common.ui.category',
    subcategory_code: 'jobForm.ui.subcategory', profession_code: 'candidate.search.profession',
    subcategory_id: 'jobForm.ui.subcategory', company_id: 'jobs.ui.company-name', country_code: 'geography.country',
    region_id: 'geography.region', city_id: 'geography.city', radius_km: 'candidate.ui.search-radius-km',
    country: 'geography.country', city: 'geography.city', location: 'geography.location',
    employment_type: 'jobs.ui.job-type', work_mode: 'jobs.ui.work-format', salary_min: 'jobForm.ui.minimum-salary',
    salary_max: 'jobForm.ui.maximum-salary', salary_currency: 'common.ui.currency', salary_period: 'common.ui.pay-period',
    experience_level: 'jobForm.ui.career-level', education_level: 'jobForm.ui.education-level',
    skills: 'common.ui.skills', languages: 'candidate.records.section.languages', benefits: 'company.public.field.benefits',
    certifications: 'jobs.detail.certificates', schedule_type: 'jobForm.fields.scheduleType',
    contract_type: 'jobForm.ui.contract-type', business_travel_required: 'jobForm.fields.businessTravel',
    published_within: 'jobs.search.publishedWithin', has_salary: 'jobs.search.hasSalary',
    verified_company: 'jobs.search.verifiedCompany', no_experience: 'jobs.search.noExperience', internship: 'jobs.search.internship',
    relocation: 'jobForm.ui.relocation-assistance', visa_sponsorship: 'jobForm.ui.visa-sponsorship', only_new: 'jobs.search.onlyNew',
};

function first(query: LocationQuery, key: string) {
    const value = query[key];
    return typeof value === 'string' ? value.trim() : '';
}

export function searchSelection(query: LocationQuery): SearchSelection {
    const filters: SearchSelection = {};
    for (const field of scalarFilters) {
        const value = first(query, field)
            || (field === 'q' ? first(query, 'search') : field === 'employment_type' ? first(query, 'type') : '');
        if (value) filters[field] = field === 'q' && !first(query, 'q') ? value.slice(0, 150) : value;
    }
    for (const field of listFilters) {
        const raw = query[field] ?? query[field + '[]'];
        const values = [...new Set((Array.isArray(raw) ? raw : [raw]).filter((item): item is string => Boolean(item)))];
        if (values.length) filters[field] = values;
    }
    for (const field of flagFilters) {
        if (['1', 'true'].includes(first(query, field))) filters[field] = '1';
    }
    const sort = sortOptions.find((option) => option === first(query, 'sort'));
    if (sort && sort !== JobSearchSort.Relevance) filters.sort = sort;
    return filters;
}

export function searchPage(query: LocationQuery): number {
    const page = Number(first(query, 'page'));
    return Number.isInteger(page) && page >= 1 && page <= 1_000_000 ? page : 1;
}

export function searchQuery(filters: SearchSelection, page = 1, preview?: string): LocationQueryRaw {
    const query: LocationQueryRaw = { ...filters };
    // Brackets preserve all selected IDs in the first server-rendered response as well as Vue Router.
    for (const field of listFilters) {
        if (filters[field]?.length) query[field + '[]'] = filters[field];
        delete query[field];
    }
    return { ...query, ...(page > 1 ? { page: String(page) } : {}), ...(preview ? { preview } : {}) };
}

export function savedSearchSelection(filters: Record<string, unknown>): SearchSelection {
    const query: LocationQuery = {};
    for (const key of [...scalarFilters, ...listFilters, ...flagFilters, 'search', 'type', 'sort']) {
        const value = filters[key];
        if (typeof value === 'string' || typeof value === 'number' || typeof value === 'boolean') {
            query[key] = String(value);
        } else if (Array.isArray(value)) {
            query[key] = value.filter((item: unknown) => typeof item === 'string' || typeof item === 'number').map(String);
        }
    }

    return searchSelection(query);
}

export function savedSearchLocation(search: { id: number; filters: Record<string, unknown> }) {
    return { name: 'candidate.jobs', query: { ...searchQuery(savedSearchSelection(search.filters)), saved_search_id: String(search.id) } };
}

export function searchSignature(selection: Record<string, unknown>): string {
    const normalized = savedSearchSelection(selection);
    for (const field of listFilters) normalized[field]?.sort();
    return JSON.stringify(normalized);
}

export function withoutFilter(selection: SearchSelection, key: FilterKey): SearchSelection {
    const next = { ...selection };
    delete next[key];
    if (key === 'category_id' || key === 'category_key') delete next.subcategory_id;
    if (key === 'profession_id' || key === 'profession_code') delete next.specialization_id;
    if (key === 'country_code') delete next.region_id;
    if (key === 'country_code' || key === 'region_id') delete next.city_id;
    if (key === 'country_code' || key === 'region_id' || key === 'city_id') delete next.radius_km;
    if (key === 'salary_currency' || key === 'salary_period') {
        delete next.salary_min;
        delete next.salary_max;
        if (isSalarySort(next.sort)) delete next.sort;
    }
    return next;
}

export function isSalarySort(sort?: SearchSort): boolean {
    return sort === JobSearchSort.SalaryAsc || sort === JobSearchSort.SalaryDesc;
}
