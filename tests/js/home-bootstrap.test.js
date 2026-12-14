import { flushPromises, mount, RouterLinkStub } from '@vue/test-utils';
import { createPinia } from 'pinia';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { nextTick } from 'vue';
import { createMemoryHistory, createRouter, RouterView } from 'vue-router';
import { loadPublicHome } from '@/modules/public/api';
import HomeLatestJobs from '@/modules/public/components/HomeLatestJobs.vue';
import HomeView from '@/modules/public/pages/HomeView.vue';
import { useLanguageStore } from '@/stores/language';

vi.mock('@/modules/public/api', () => ({ loadPublicHome: vi.fn() }));

const empty = {
    total_jobs: 0, total_hiring_companies: 0,
    quick_counts: { today: 0, week: 0, remote: 0, salary: 0 },
    latest_jobs: [], popular_professions: [], categories: [], companies: [], cities: [],
};
const overview = {
    ...empty, total_jobs: 1, total_hiring_companies: 1,
    quick_counts: { ...empty.quick_counts, week: 1 },
    latest_jobs: [{
        id: 1, slug: 'developer', title: 'Developer', description: 'Web', location: null, type: null,
        salary_range: null, posted_at: null, company: { name: 'Test', logo: null },
    }],
    categories: [{ id: 2, name: 'Technology', jobs_count: 1, icon: null }],
    popular_professions: [{ id: 3, name: 'Developer', jobs_count: 1 }],
    cities: [{ city_id: 4, name: 'Vilnius', country: 'LT', jobs_count: 1 }],
    companies: [{ id: 5, name: 'Test', slug: 'test', jobs_count: 1, logo: null, website: null, verified: false, description: null }],
};
const external = {
    employer: 'Test', expires_on: '2027-01-01', source_url: 'https://example.org/source',
    title: 'Editor', number: 'lt-1', url: 'https://example.org/lt-1', license_url: 'https://example.org/license',
    summary: 'News', municipality: 'Vilnius', pay: null, pay_basis: null, currency: null, lpk: null, sodra_k6: null,
};
const response = data => ({ data: { data } });

function embed(data, path = '/', locale = 'en') {
    const node = document.createElement('script');
    node.id = 'initial-home';
    node.type = 'application/json';
    node.dataset.path = path;
    node.dataset.locale = locale;
    node.textContent = typeof data === 'string' ? data : JSON.stringify(data);
    document.head.append(node);
}

async function openHome(query = {}) {
    const router = createRouter({
        history: createMemoryHistory(),
        routes: [
            { path: '/', name: 'home', component: HomeView },
            { path: '/jobs', name: 'jobs', component: { template: '<div />' } },
        ],
    });
    await router.push({ name: 'home', query });
    const wrapper = mount(RouterView, {
        attachTo: document.body,
        global: {
            plugins: [createPinia(), router],
            stubs: { RouterLink: RouterLinkStub, HomeJobSearch: true, HomeGuides: true, JobList: true, UiIcon: true },
        },
    });
    return { router, wrapper, state: () => wrapper.getComponent(HomeLatestJobs).props() };
}

afterEach(() => {
    document.getElementById('initial-home')?.remove();
    history.replaceState(null, '', '/');
});

describe('home overview on the first document', () => {
    it('renders the current document immediately, focuses sections and reloads on re-entry', async () => {
        history.replaceState(null, '', '/_/lang/en/section/candidate');
        embed(overview);
        const { router, wrapper, state } = await openHome({ lang: 'en', section: 'candidate' });
        expect(loadPublicHome).not.toHaveBeenCalled();
        expect(state()).toEqual({ overview, loading: false, error: '' });
        expect(document.getElementById('initial-home')).toBeNull();
        expect(wrapper.get('[data-test="home-quick-week"]').text()).toContain('1');
        expect(wrapper.get('.home-directories').text()).toContain('Vilnius');
        expect(document.activeElement.id).toBe('home-candidate');
        await router.push({ query: { section: 'employer' } });
        expect(document.activeElement.id).toBe('home-employer');
        expect(loadPublicHome).not.toHaveBeenCalled();

        loadPublicHome.mockResolvedValueOnce(response(empty));
        await router.push({ name: 'jobs' });
        await router.push({ name: 'home' });
        await flushPromises();
        expect(loadPublicHome).toHaveBeenCalledTimes(1);
        expect(state().overview).toEqual(empty);
    });

    it('keeps links to each external vacancy and its source without another request', async () => {
        const partner = {
            title: 'Designer', country: 'LV', number: 'lv-1', employer: null, expires_on: '2027-01-02',
            location: null, category: null, pay_min: null, pay_max: null,
            url: 'https://example.org/lv-1', source_url: 'https://example.org/partner',
        };
        const page = item => ({ total: 1, last_page: 1, data: [item] });
        embed({ ...empty, total_jobs: 2, partners: page(partner), uzt: page(external) });
        const { wrapper } = await openHome();
        await vi.waitFor(() => expect(wrapper.findAll('.external-job-list')).toHaveLength(2));
        const destinations = wrapper.findAll('.external-job-list a').map(link => link.attributes('href'));
        expect(destinations).toEqual(expect.arrayContaining([
            external.url, external.source_url, external.license_url, partner.url, partner.source_url,
        ]));
        expect(loadPublicHome).not.toHaveBeenCalled();
    });

    it.each([
        ['missing data'], ['wrong path', overview, '/jobs'], ['wrong locale', overview, '/', 'lt'],
        ['broken JSON', '{'], ['missing fields', {}], ['wrong envelope', { data: overview }],
        ['missing counts', { ...empty, quick_counts: {} }], ['broken directory', { ...empty, cities: [null] }],
        ['incomplete job', { ...empty, latest_jobs: [{}] }], ['incomplete feed', { ...empty, partners: {} }],
        ['invalid source', { ...empty, uzt: { total: 1, last_page: 1, data: [{ ...external, source_url: null }] } }],
    ])('loads the regular overview for %s', async (_, ...args) => {
        if (args.length) embed(...args);
        loadPublicHome.mockResolvedValueOnce(response(overview));
        const { state } = await openHome();
        await flushPromises();
        expect(document.getElementById('initial-home')).toBeNull();
        expect(loadPublicHome).toHaveBeenCalledTimes(1);
        expect(loadPublicHome.mock.calls[0][0].fresh).toBe(false);
        expect(state()).toEqual({ overview, loading: false, error: '' });
    });

    it('accepts empty results and ignores a late response from a previous language', async () => {
        embed(empty);
        const { state } = await openHome();
        expect(state().overview).toEqual(empty);
        expect(loadPublicHome).not.toHaveBeenCalled();
        const pending = Promise.withResolvers();
        loadPublicHome.mockReturnValueOnce(pending.promise).mockResolvedValueOnce(response(overview));
        const language = useLanguageStore();
        language.current = 'lt';
        await nextTick();
        expect(state()).toEqual({ overview: null, loading: true, error: '' });
        language.current = 'en';
        await flushPromises();
        expect(loadPublicHome.mock.calls[0][0].signal.aborted).toBe(true);
        pending.resolve(response(empty));
        await flushPromises();
        expect(state()).toEqual({ overview, loading: false, error: '' });
    });

    it('requests fresh data when retrying after an API error', async () => {
        loadPublicHome.mockRejectedValueOnce(new Error()).mockResolvedValueOnce(response(overview));
        const { wrapper, state } = await openHome();
        await vi.waitFor(() => expect(wrapper.find('[data-test="state-action"]').exists()).toBe(true));
        expect(state().error).toBeTruthy();
        await wrapper.get('[data-test="state-action"]').trigger('click');
        await flushPromises();
        expect(loadPublicHome.mock.calls[1][0].fresh).toBe(true);
        expect(state()).toEqual({ overview, loading: false, error: '' });
    });
});
