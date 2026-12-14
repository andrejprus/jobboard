import { JobSearchSort, SalaryPeriod } from '@/generated/enums';
import type { PublicReferenceEntry } from '@/types/openapi.generated';
import type { LocationQuery, LocationQueryRaw } from 'vue-router';

export const jobSearchFiltersId = 'job-search-filters';
export const jobSearchFilterFormId = 'job-search-filter-form';

export const scalarFilters = [
    'salary_type', 'min_openings', 'max_weekly_hours', 'workload_percent',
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
export const payModelLabels: Record<string, string> = {
    fixed: 'jobs.external.payFixed', variable: 'jobs.external.payVariable', mixed: 'jobs.external.payMixed',
};
export const flagFilters = ['experience_required', 'driving_license_required', 'access_to_own_car', 'has_salary', 'verified_company', 'no_experience', 'internship', 'relocation', 'visa_sponsorship', 'only_new', 'business_travel_required'] as const;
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
            // A profession can move between the single field and the list as chips are added or removed.
            const alternate: keyof FilterLabels = field === 'profession_id' ? `profession_ids:${value}`
                : field === 'profession_ids' ? `profession_id:${value}` : key;
            const label = resolved[key] ?? resolved[alternate] ?? previous[key] ?? previous[alternate];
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
    experience_required: 'jobs.external.experienceRequired', driving_license_required: 'jobs.external.drivingLicenseRequired',
    access_to_own_car: 'jobs.external.ownCarRequired', salary_type: 'jobs.external.payModel',
    min_openings: 'jobs.external.openingsMin', max_weekly_hours: 'jobs.external.weeklyHoursMax', workload_percent: 'jobs.external.scopePercent',
    q: 'common.fields.search', profession_id: 'candidate.search.profession', category_id: 'common.ui.category',
    specialization_id: 'jobForm.taxonomy.specialization',
    category_ids: 'jobs.discovery.categories', subcategory_ids: 'jobs.discovery.subcategories',
    profession_ids: 'jobs.discovery.professions', category_key: 'common.ui.category',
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

// A draft can explicitly clear a field before Vue Router omits it from the address.
type SearchInput = Partial<LocationQuery>;

function first(query: SearchInput, key: string) {
    const value = query[key];
    return typeof value === 'string' ? value.trim() : '';
}

function uniqueIds(...raw: (LocationQuery[string] | undefined)[]) {
    const values = new Set<string>();
    for (const part of raw) {
        if (part == null) continue;
        for (const value of Array.isArray(part) ? part : [part]) {
            const id = value?.trim();
            if (id) values.add(id);
        }
    }
    return [...values];
}

const occupationLevels = ['category_id', 'subcategory_id'] as const;
type OccupationLevel = typeof taxonomyFields[number]['primary'];

// Keep a legacy scalar path intact. If either level is a list, merge every spelling
// into the list contract so the API does not also require a separate scalar match.
function mergeOccupationLists(filters: SearchSelection, query: SearchInput) {
    if (!occupationLevels.some((field) => filters[`${field}s`] || Array.isArray(query[field]) || query[field + '[]'])) return;
    for (const field of occupationLevels) {
        const values = uniqueIds(filters[`${field}s`], query[field], query[field + '[]']);
        if (values.length) filters[`${field}s`] = values;
        delete filters[field];
    }
}

export function sameFilter(a: SearchFilters[FilterKey], b: SearchFilters[FilterKey]) {
    return a === b || (Array.isArray(a) && Array.isArray(b) && a.length === b.length && a.every((value, i) => value === b[i]));
}

export function sameSidebarFilters(a: SearchSelection, b: SearchSelection) {
    return scalarFilters.every((field) => field === 'q' || a[field] === b[field])
        && flagFilters.every((field) => a[field] === b[field])
        && listFilters.every((field) => sameFilter(a[field], b[field]));
}

export function sameFilters(a: SearchSelection, b: SearchSelection) {
    return a.q === b.q && a.sort === b.sort && sameSidebarFilters(a, b);
}

export function salaryAmount(value: string) {
    return value.trim().replace(',', '.');
}

export function searchSelection(query: SearchInput): SearchSelection {
    const filters: SearchSelection = {};
    for (const field of scalarFilters) {
        const value = first(query, field)
            || (field === 'q' ? first(query, 'search').slice(0, 150) : field === 'employment_type' ? first(query, 'type') : '');
        if (value) filters[field] = field === 'salary_min' || field === 'salary_max' ? salaryAmount(value) : value;
    }
    for (const field of listFilters) {
        const values = uniqueIds(query[field], query[field + '[]']);
        if (values.length) filters[field] = values;
    }
    mergeOccupationLists(filters, query);
    // Profession lists must not turn a single category path into a group selection.
    const repeated = Array.isArray(query.profession_id) ? query.profession_id : undefined;
    if (repeated || query['profession_id[]']) {
        const values = uniqueIds(filters.profession_ids, repeated, query['profession_id[]']);
        if (values.length) filters.profession_ids = values;
    }
    for (const field of flagFilters) {
        if (['1', 'true'].includes(first(query, field))) filters[field] = '1';
    }
    const requestedSort = first(query, 'sort');
    const sort = sortOptions.find((option) => option === requestedSort);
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

const savedKeys = [...scalarFilters, ...listFilters, ...flagFilters, 'search', 'type', 'sort',
    ...[...listFilters, ...taxonomyFields.map(({ primary }) => primary)].map((key) => key + '[]')];

export function savedSearchSelection(filters: Record<string, unknown>): SearchSelection {
    const query: LocationQuery = {};
    for (const key of savedKeys) {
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
    for (const { field, primary } of taxonomyFields) {
        if (!normalized[primary]) continue;
        normalized[field] = selectedIds(normalized, primary);
        delete normalized[primary];
    }
    for (const field of listFilters) normalized[field]?.sort();
    return JSON.stringify(normalized, savedKeys);
}

export function withoutFilter(selection: SearchSelection, key: FilterKey, value?: string, parents?: Record<string, string>): SearchSelection {
    const next = { ...selection };
    if (key === 'profession_id' || key === 'profession_ids') {
        // Keep unresolved legacy codes separate until an explicit picker selection replaces them.
        if (!selection.profession_code) {
            const removed = key === 'profession_id' ? selection.profession_id : value;
            const ids = key === 'profession_ids' && value === undefined ? uniqueIds(selection.profession_id)
                : selectedIds(selection, 'profession_id').filter((id) => id !== removed);
            return withProfessions(selection, ids);
        }
        delete next.specialization_id;
    }
    if ((key === 'category_ids' || key === 'subcategory_ids') && value && !selection[key]?.includes(value)) return next;
    if (key === 'subcategory_ids' && value && parents?.[value] && next.category_ids) {
        const parent = parents[value];
        if (!next.subcategory_ids?.some(id => id !== value && parents[id] === parent)) {
            const remaining = next.category_ids.filter(id => id !== parent);
            if (remaining.length) next.category_ids = remaining;
            else delete next.category_ids;
        }
    }
    if (key === 'category_ids' && value && parents && next.subcategory_ids) {
        const branches = next.subcategory_ids.filter((id) => parents[id] !== value);
        if (branches.length) next.subcategory_ids = branches;
        else delete next.subcategory_ids;
    }
    const list = value === undefined ? undefined : listFilters.find((field) => field === key);
    const remaining = list && selection[list]?.filter((item) => item !== value);
    if (list && remaining?.length) next[list] = remaining;
    else delete next[key];
    if (key === 'category_ids' || key === 'subcategory_ids') {
        return withOccupations(selection, next.category_ids ?? [], next.subcategory_ids ?? []);
    }
    if (key === 'category_id' || key === 'category_key') {
        delete next.subcategory_id;
        delete next.subcategory_code;
    }
    if (key === 'subcategory_id' || key === 'subcategory_code') {
        delete next.category_id;
        delete next.category_key;
    }
    if (key === 'profession_code') delete next.specialization_id;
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

export function withSalaryUnits(selection: SearchSelection): SearchSelection {
    if (selection.salary_currency && selection.salary_period) return selection;
    return {
        ...selection,
        salary_currency: selection.salary_currency || defaultSalarySearch.salary_currency,
        salary_period: selection.salary_period || defaultSalarySearch.salary_period,
    };
}

export function selectedIds(selection: SearchSelection, key: OccupationLevel): string[] {
    return uniqueIds(selection[`${key}s`], selection[key]);
}

export function withProfessions(selection: SearchSelection, ids: string[]): SearchSelection {
    const next = { ...selection };
    const values = uniqueIds(ids);
    const previous = selectedIds(selection, 'profession_id');
    delete next.profession_code;
    delete next.profession_id;
    delete next.profession_ids;
    if (values.length !== 1 || previous.length !== 1 || values[0] !== previous[0]) delete next.specialization_id;
    if (values.length === 1) next.profession_id = values[0];
    else if (values.length) next.profession_ids = values;
    return next;
}

export function professionParent(categories: string[], branches: string[], registryId: number | null): number | null {
    if (categories.length > 1 || branches.length > 1) return null;
    return branches.length ? Number(branches[0]) : registryId;
}

export function withProfession(selection: SearchSelection, entry?: Pick<PublicReferenceEntry, 'id' | 'category_id' | 'subcategory_id'>): SearchSelection {
    const next = { ...selection };
    // A profession can fill an empty path, but must never replace a deliberate group selection.
    if (entry?.category_id && !next.category_ids?.length && !next.subcategory_ids?.length) {
        next.category_id = String(entry.category_id);
        next.subcategory_id = entry.subcategory_id ? String(entry.subcategory_id) : undefined;
    }
    const id = entry ? String(entry.id) : undefined;
    if (next.profession_id !== id) delete next.specialization_id;
    next.profession_id = id;
    return next;
}

export function withOccupations(selection: SearchSelection, categories: string[], subcategories: string[]): SearchSelection {
    const groups = { category_ids: uniqueIds(categories), subcategory_ids: uniqueIds(subcategories) };
    const changed = occupationLevels.some((key) => {
        const previous = new Set(selectedIds(selection, key));
        const values = groups[`${key}s`];
        return previous.size !== values.length || values.some((id) => !previous.has(id));
    });
    const next: SearchSelection = { ...selection, ...groups };
    if (!groups.category_ids.length) delete next.category_ids;
    if (!groups.subcategory_ids.length) delete next.subcategory_ids;
    for (const key of ['category_id', 'subcategory_id', 'category_key', 'subcategory_code'] as const) delete next[key];
    if (changed && (groups.category_ids.length || groups.subcategory_ids.length)) return withProfessions(next, []);
    return next;
}

type LocationSelection = { country: string | null; region: number | null; city: number | null };
export function withLocation(selection: SearchSelection, location: LocationSelection): SearchSelection {
    const city = location.city == null ? undefined : String(location.city);
    return {
        ...selection,
        country_code: location.country || undefined,
        region_id: location.region == null ? undefined : String(location.region),
        city_id: city,
        radius_km: city && city === selection.city_id ? selection.radius_km : undefined,
        country: undefined,
        city: undefined,
        location: undefined,
    };
}
