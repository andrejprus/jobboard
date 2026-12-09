import { h } from 'vue';
import { createRouter, createMemoryHistory } from 'vue-router';
import { createPinia, setActivePinia } from 'pinia';
import { mount, flushPromises } from '@vue/test-utils';
import { routes } from '@/router';
import { useAuthStore } from '@/stores/auth';

export { flushPromises };

const Stub = { name: 'RouteStub', render: () => h('div', { 'data-test': 'route-stub' }) };

// A router with every real route name and path (so every <router-link :to="{ name }"> resolves)
// but stub pages, an in-memory history and no guard: view tests control the user themselves.
export function makeRouter() {
    return createRouter({
        history: createMemoryHistory(),
        routes: routes.map((r) => ({ path: r.path, name: r.name, meta: r.meta, component: Stub })),
    });
}

export const seeker = Object.freeze({ id: 7, name: 'Sam Seeker', email: 'sam@example.com', role: 'seeker', company: null, skills: [] });
export const employer = Object.freeze({
    id: 3,
    name: 'Erin Employer',
    email: 'erin@example.com',
    role: 'employer',
    company: { id: 11, name: 'Acme Corp' },
    skills: [],
});

/**
 * Mount a page with a fresh pinia and a router already at `path`.
 * `user`: an object logs that user in, `null` is a guest, undefined leaves the store untouched.
 * `before(auth)`: prepare the auth store before the component mounts.
 */
export async function mountPage(Component, { path = '/', user, props, attachTo, before } = {}) {
    const pinia = createPinia();
    setActivePinia(pinia);
    if (user !== undefined) useAuthStore().setUser(user ? structuredClone(user) : null);
    if (before) before(useAuthStore());
    const router = makeRouter();
    await router.push(path);
    await router.isReady();
    const wrapper = mount(Component, { props, attachTo, global: { plugins: [pinia, router] } });
    await flushPromises();
    return { wrapper, router, pinia, auth: useAuthStore() };
}

// axios-shaped failures
export function httpError(status, data = {}) {
    return Object.assign(new Error(`Request failed with status code ${status}`), { response: { status, data } });
}

export function networkError() {
    return new Error('Network Error');
}

// a promise whose resolution the test controls (to observe loading states)
export function deferred() {
    let resolve;
    let reject;
    const promise = new Promise((res, rej) => {
        resolve = res;
        reject = rej;
    });
    return { promise, resolve, reject };
}

// api.get mock that answers by URL: routes = { '/jobs': data | Error | (config) => data }
export function respondByUrl(mockFn, table) {
    mockFn.mockImplementation(async (url, config) => {
        if (!(url in table)) throw new Error(`unexpected GET ${url}`);
        const value = table[url];
        if (value instanceof Error) throw value;
        return { data: typeof value === 'function' ? value(config) : value };
    });
}

export function makeJob(overrides = {}) {
    return {
        id: 42,
        title: 'Senior Laravel Developer',
        slug: 'senior-laravel-developer',
        description: 'Build things.\nShip them.\n\nRepeat.',
        location: 'Remote',
        salary_range: '$100k - $120k',
        status: 'active',
        created_at: '2 hours ago',
        posted_at: '2026-12-09T08:00:00+00:00',
        company: { id: 11, name: 'Acme Corp', slug: 'acme-corp', logo: null, website: 'https://acme.example', description: 'We make anvils.' },
        category: 'Engineering',
        category_id: 1,
        type: 'Full-time',
        job_type_id: 1,
        skills: [{ id: 1, name: 'PHP' }, { id: 2, name: 'Laravel' }],
        ...overrides,
    };
}
