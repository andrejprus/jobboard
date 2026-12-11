import { createRouter, createMemoryHistory } from 'vue-router';
import { createPinia, setActivePinia } from 'pinia';
import { mount, flushPromises } from '@vue/test-utils';
import { QueryClient, VueQueryPlugin } from '@tanstack/vue-query';
import App from '@/App.vue';
import { routes, authGuard, sweepFlash } from '@/router';
import { useAuthStore } from '@/stores/auth';
import api from '@/api/client';
import { useFlashStore } from '@/stores/flash';
import { TranslationPermission } from '@/generated/enums';
import { seeker, employer } from '../helpers';

export { flushPromises, seeker, employer };

export const ADMIN_ABILITIES = [
    'admin.overview', 'admin.users', 'admin.companies', 'admin.jobs', 'admin.moderation',
    'admin.quality', 'admin.security', 'admin.technical', 'admin.avatar-media', 'admin.seo', 'admin.settings', 'admin.audit',
    'admin.candidates', 'admin.references', 'admin.languages', ...Object.values(TranslationPermission),
];

// the three audiences as /api/user describes them
export const candidate = Object.freeze({ ...seeker, cabinet: 'candidate', abilities: ['applications.own', 'profile.own'] });
export const employerUser = Object.freeze({ ...employer, cabinet: 'employer', abilities: [] });
export const admin = Object.freeze({ id: 1, name: 'Ada Admin', email: 'ada@example.com', role: 'seeker', cabinet: 'admin', company: null, skills: [], abilities: ADMIN_ABILITIES });

export const USERS = { guest: null, candidate, employer: employerUser, admin };

// The real route table with the real guard and flash sweeping, in memory.
export function appRouter() {
    const router = createRouter({ history: createMemoryHistory(), routes });
    router.beforeEach(authGuard);
    router.afterEach(sweepFlash);
    return router;
}

// A fresh pinia with `user` signed in (null = guest) and a router that has not navigated yet.
export function freshApp(user) {
    const pinia = createPinia();
    setActivePinia(pinia);
    useAuthStore().setUser(user ? structuredClone(user) : null);
    const router = appRouter();
    const queryClient = new QueryClient({ defaultOptions: { queries: { retry: false } } });
    return { pinia, router, plugins: [pinia, router, [VueQueryPlugin, { queryClient }]], auth: useAuthStore(), flash: useFlashStore() };
}

// Real routes, real guard, real layouts, mounted through App.vue, at `path`.
export async function mountApp({ path, user, attachTo } = {}) {
    const ctx = freshApp(user);
    await ctx.router.push(path);
    await ctx.router.isReady();
    const wrapper = mount(App, { attachTo, global: { plugins: ctx.plugins } });
    await flushPromises();
    return { wrapper, ...ctx };
}

// where a user ends up after trying to open `path`
export async function visit(user, path) {
    const { router, flash } = freshApp(user);
    await router.push(path);
    return { fullPath: router.currentRoute.value.fullPath, name: router.currentRoute.value.name, flash: flash.items.map((i) => i.message) };
}

export function mockWorkspaceReads(user) {
    api.get.mockImplementation(async (url) => {
        if (url === '/user') return { data: user };
        if (url === '/jobs') return { data: { data: [], meta: { current_page: 1, last_page: 1, total: 0 } } };
        if (url === '/employer/applications') return { data: [] };
        if (url === '/conversations' || url === '/categories' || url === '/job-types') return { data: [] };
        if (url === '/v1/public/languages') return { data: { data: [] } };
        if (url === '/v1/employer/companies') return { data: {
            default_company_id: user?.company?.id ?? null,
            data: user?.company ? [{
                ...user.company,
                abilities: ['jobs.view', 'jobs.manage', 'candidates.search', 'applications.view', 'talent.manage', 'tasks.manage', 'team.manage', 'analytics.view', 'offers.view'],
                can_create_jobs: true,
            }] : [],
        } };
        throw new Error(`No response fixture for ${url}`);
    });
}
