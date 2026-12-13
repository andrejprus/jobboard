import { describe, expect, it, vi } from 'vitest';
import { parseQuery, stringifyQuery } from 'vue-router';
import api from '@/api/client';
import HomeJobSearch from '@/modules/public/components/HomeJobSearch.vue';
import JobDiscoveryView from '../pages/JobDiscoveryView.vue';
import JobIndex from '../pages/JobIndex.vue';
import {
    professionParent, savedSearchLocation, searchQuery, searchSelection, searchSignature, withProfession, withoutFilter,
} from '../utils/searchFilters';
import { deferred, flushPromises, mountPage, respondByUrl, seeker } from '../../../../../tests/js/helpers';

vi.mock('@/api/client', async (importOriginal) => ({
    ...(await importOriginal()),
    default: { get: vi.fn(), put: vi.fn() },
}));

const categories = [
    { id: 1, registry_id: 101, name: 'Logistics' },
    { id: 2, registry_id: 102, name: 'Engineering' },
    { id: 3, registry_id: 103, name: 'Healthcare' },
];
// Public category ids and registry ids belong to different namespaces.
const branches = [
    { id: 1, parent_id: 102, category_id: 2, name: 'Welding' },
    { id: 7, parent_id: 102, category_id: 2, name: 'Mechanics' },
    { id: 8, parent_id: 103, category_id: 3, name: 'Nursing' },
];
const groups = { category_ids: ['1', '2', '3'], subcategory_ids: ['1', '7', '8'] };
const siblings = [
    { id: 9, parent_id: 102, category_id: 2, name: 'Electrical installations' },
    { id: 10, parent_id: 103, category_id: 3, name: 'Pharmacy' },
];
const query = searchQuery(groups);
const saved = { id: 9, title: 'Mixed roles', filters: { category_ids: [1, 2, 3], subcategory_ids: [1, 7, 8] } };
const labels = (field, rows) => rows.map(({ id, name }) => ({ field, value: String(id), label: name }));
const results = {
    data: [], meta: { total: 0, last_page: 1 },
    filter_labels: [...labels('category_ids', categories), ...labels('subcategory_ids', branches)],
};
const sources = {
    '/v1/public/references/categories': { data: categories },
    '/v1/public/references/subcategories': ({ params }) => ({
        data: [...branches, ...siblings].filter((branch) => !params.parent_id || branch.parent_id === params.parent_id),
    }),
    '/v1/public/references/employment_types': { data: [] },
    '/v1/public/references/work_formats': { data: [] },
    '/jobs': results,
    '/v1/candidate/jobs': results,
    '/v1/candidate/saved-searches': { data: [saved], meta: { last_page: 1 } },
};
const stubs = { teleport: true };
const settle = async () => {
    await vi.dynamicImportSettled();
    await flushPromises();
};
const chip = (wrapper, text) => wrapper.findAll('.job-filter-chips li button').find(button => button.text().includes(text));

async function chooseMixedGroups(wrapper) {
    await wrapper.get('[data-test="occupation-filter-open"]').trigger('click');
    await settle();
    const check = (kind, id) => wrapper.find(`[data-occupation-kind="${kind}"] [data-occupation-id="${id}"]`);
    await vi.waitFor(() => expect(check('categories', 1).exists()).toBe(true));
    await check('categories', 1).setValue(true);
    for (const root of [2, 3]) {
        const row = check('categories', root).element.closest('[data-occupation-kind="categories"]');
        row.querySelector('button[aria-expanded]').click();
        await flushPromises();
        for (const branch of branches.filter(entry => entry.category_id === root)) {
            await check('subcategories', branch.id).setValue(true);
            await flushPromises();
        }
    }
    await wrapper.get('[data-test="occupation-filter-apply"]').trigger('click');
    await settle();
}

describe('mixed occupation searches', () => {
    it('combines legacy and bracketed values while keeping a single old path compatible', () => {
        const historical = { category_id: '2', subcategory_id: '7' };
        expect(searchSelection(historical)).toEqual(historical);
        expect(withoutFilter({ ...historical, q: 'jobs' }, 'subcategory_id')).toEqual({ q: 'jobs' });
        expect(withoutFilter({ category_key: 'engineering', subcategory_code: 'welding' }, 'subcategory_code')).toEqual({});
        expect(searchSignature(historical)).toEqual(searchSignature({ category_ids: [2], subcategory_ids: [7] }));
        const parsed = searchSelection(parseQuery('category_id=3&category_ids=1&category_ids[]=2&subcategory_id=1&subcategory_id=7&subcategory_id=8'));
        expect(parsed).toEqual(groups);
        expect(searchSelection(parseQuery(stringifyQuery(searchQuery(parsed))))).toEqual(groups);
        expect(savedSearchLocation({ ...saved, filters: query }).query).toEqual({ ...query, saved_search_id: '9' });
        expect(withProfession(groups, { id: 11, category_id: 2, subcategory_id: 1 })).toEqual({ ...groups, profession_id: '11' });
        expect(professionParent(['1', '2'], ['1'], null)).toBeNull();
    });

    it('uses the same complete selection for the home form and its advanced search link', async () => {
        respondByUrl(api.get, sources);
        const { wrapper, router } = await mountPage(HomeJobSearch, { path: '/?lang=en', stubs });
        await wrapper.get('button[aria-controls="home-job-filters"]').trigger('click');
        await settle();
        await chooseMixedGroups(wrapper);
        const target = new URL(wrapper.get('a[href*="advanced=1"]').attributes('href'), window.location.origin);
        expect(searchSelection(parseQuery(target.search))).toEqual(groups);
        await wrapper.get('form').trigger('submit');
        await settle();
        expect(router.currentRoute.value.query).toEqual({ ...query, lang: 'en' });
        wrapper.unmount();
    });

    it('preserves the current location and keyword when applying multiple groups in the directory', async () => {
        respondByUrl(api.get, {
            ...sources,
            '/v1/public/job-discovery/regions/4': { data: {
                root: 'countries', kind: 'regions', page: 1, last_page: 1, jobs_count: 0,
                hierarchy: [{ id: 4, name: 'Vilnius', kind: 'regions' }],
                filters: { country_code: 'LT', region_id: 4 }, children: [], cities: [], categories: [],
                popular_professions: [], skills: [], companies: [], latest_jobs: [],
            } },
        });
        const { wrapper, router } = await mountPage(JobDiscoveryView, {
            path: '/job-locations/regions/4?lang=en&q=jobs', props: { root: 'countries' }, stubs,
        });
        await chooseMixedGroups(wrapper);
        expect(router.currentRoute.value.query).toEqual({ ...query, lang: 'en', q: 'jobs', country_code: 'LT', region_id: '4' });
        wrapper.unmount();
    });

    it('removes just one branch or one whole parent after applying the picker, and restores them on Back', async () => {
        respondByUrl(api.get, sources);
        const { wrapper, router } = await mountPage(JobIndex, { path: '/jobs?lang=en', stubs });
        await wrapper.get('.job-filter-trigger button').trigger('click');
        await settle();
        await chooseMixedGroups(wrapper);
        const latest = () => api.get.mock.calls.filter(([url]) => url === '/jobs').at(-1)[1].params;
        expect(latest()).toEqual({ ...groups, page: 1 });
        await chip(wrapper, 'Welding').trigger('click');
        await settle();
        expect(latest()).toEqual({ ...groups, subcategory_ids: ['7', '8'], page: 1 });
        const prior = api.get.mock.calls.filter(([url]) => url.endsWith('/references/subcategories')).length;
        await chip(wrapper, 'Engineering').trigger('click');
        await settle();
        expect(api.get.mock.calls.filter(([url]) => url.endsWith('/references/subcategories'))).toHaveLength(prior);
        expect(latest()).toEqual({ category_ids: ['1', '3'], subcategory_ids: ['8'], page: 1 });
        router.back();
        await settle();
        expect(latest()).toEqual({ ...groups, subcategory_ids: ['7', '8'], page: 1 });
        await wrapper.get('.job-filter-chips > button').trigger('click');
        await settle();
        expect(router.currentRoute.value.query).toEqual({ lang: 'en' });
        expect(latest()).toEqual({ page: 1 });
        wrapper.unmount();
    });

    it('can edit a restored candidate search directly from the chips without opening the drawer', async () => {
        respondByUrl(api.get, sources);
        api.put.mockImplementation(async (_, filters) => ({ data: { data: { ...saved, filters } } }));
        const { wrapper, router } = await mountPage(JobIndex, {
            path: savedSearchLocation(saved), props: { candidate: true }, user: seeker, stubs,
        });
        await settle();
        expect(wrapper.text()).toContain(saved.title);
        await chip(wrapper, 'Engineering').trigger('click');
        await settle();
        const filters = { category_ids: ['1', '3'], subcategory_ids: ['8'] };
        expect(router.currentRoute.value.query).toEqual({ ...searchQuery(filters), saved_search_id: '9' });
        expect(api.get).toHaveBeenCalledWith('/v1/candidate/jobs', expect.objectContaining({ params: { ...filters, page: 1 } }));
        await wrapper.get('.job-search-save').trigger('click');
        await settle();
        expect(api.put).toHaveBeenCalledWith('/v1/candidate/saved-searches/9', filters, undefined);
        wrapper.unmount();
    });

    it('removes the parent of the final child across reference pages without opening the drawer', async () => {
        const rows = Array.from({ length: 21 }, (_, i) => ({ id: 40 + i, category_id: i ? 2 : 3, name: 'Branch ' + i }));
        const parentsPage = vi.fn(({ params }) => ({ data: rows.filter(row => params.ids.includes(String(row.id))) }));
        respondByUrl(api.get, {
            ...sources,
            '/v1/public/references/subcategories': parentsPage,
            '/jobs': { ...results, filter_labels: [...labels('category_ids', categories), ...labels('subcategory_ids', rows)] },
        });
        const filters = { category_ids: ['1', '2', '3'], subcategory_ids: rows.map(row => String(row.id)) };
        const { wrapper, router } = await mountPage(JobIndex, { path: { name: 'jobs', query: searchQuery(filters) }, stubs });
        await settle();
        await chip(wrapper, 'Branch 0').trigger('click');
        await settle();
        expect(parentsPage.mock.calls.map(([opt]) => opt.params.ids.length)).toEqual([20, 1]);
        expect(searchSelection(router.currentRoute.value.query)).toEqual({
            category_ids: ['1', '2'], subcategory_ids: filters.subcategory_ids.slice(1),
        });
        wrapper.unmount();
    });

    it('leaves the query untouched if a parent could not be resolved', async () => {
        respondByUrl(api.get, { ...sources, '/v1/public/references/subcategories': { data: [] } });
        const { wrapper, router } = await mountPage(JobIndex, { path: { name: 'jobs', query }, stubs });
        await settle();
        await chip(wrapper, 'Nursing').trigger('click');
        await settle();
        expect(router.currentRoute.value.query).toEqual(query);
        wrapper.unmount();
    });

    it('ignores a delayed parent lookup after leaving the previous search', async () => {
        const delayed = deferred();
        api.get.mockImplementation(async (url) => url.endsWith('/references/subcategories') ? delayed.promise : { data: results });
        const { wrapper, router } = await mountPage(JobIndex, { path: { name: 'jobs', query }, stubs });
        await settle();
        await chip(wrapper, 'Engineering').trigger('click');
        const request = api.get.mock.calls.find(([url]) => url.endsWith('/references/subcategories'))[1];
        expect(request.params.ids).toEqual(groups.subcategory_ids);
        await router.push('/jobs?q=elsewhere');
        expect(request.signal.aborted).toBe(true);
        delayed.resolve({ data: { data: branches } });
        await settle();
        expect(router.currentRoute.value.query).toEqual({ q: 'elsewhere' });
        wrapper.unmount();
    });
});
