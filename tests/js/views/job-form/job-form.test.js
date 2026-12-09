import { createPinia } from 'pinia';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';
import { h } from 'vue';
import { createMemoryHistory, createRouter, RouterView } from 'vue-router';
import api from '@/services/api';
import JobFormView from '@/modules/employer/job-form/JobFormView.vue';
import { defaults } from '@/modules/employer/job-form/jobFormFields';

vi.mock('@/services/api', async (original) => ({
    ...(await original()),
    default: { get: vi.fn(), post: vi.fn(), patch: vi.fn(), delete: vi.fn() },
}));

const selectedOptions = {
    company: { id: 2, name: 'Engineering company' },
    can_create: true,
    references: {
        categories: [{ id: 11, name: 'Engineering' }], subcategories: [],
        employment_types: [{ id: 5, name: 'Full time' }], languages: [{ code: 'en', name: 'English' }],
        work_formats: [{ code: 'onsite', name: 'On-site' }], countries: [], regions: [], cities: [],
        currencies: [], language_levels: [], education_levels: [], contract_types: [],
    },
    departments: [], recruiters: [], career_levels: ['senior'], priorities: ['normal'],
    salary_periods: ['monthly'], salary_bases: ['gross'], contact_visibilities: ['hidden', 'public'],
    question_types: ['text', 'textarea', 'number', 'boolean', 'single', 'multiple'],
};

const apiUrl = '/v1/employer/job-form';
const landing = { render: () => h('p', 'Vacancy published') };
let wrapper;

async function render(path = '/employer/jobs/new?company_id=2') {
    const router = createRouter({ history: createMemoryHistory(), routes: [
        { path: '/employer/jobs/new', component: JobFormView },
        { path: '/employer/jobs/:id/edit', component: JobFormView },
        { path: '/employer/jobs/:id', component: landing },
        { path: '/employer/jobs/drafts', component: landing },
    ] });
    await router.push(path);
    await router.isReady();
    wrapper = mount({ render: () => h(RouterView) }, { global: { plugins: [router, createPinia()] }, attachTo: document.body });
    await flushPromises();

    return router;
}

function click(label) {
    const button = wrapper.findAll('button').find((candidate) => candidate.text() === label);
    if (!button) throw new Error('Missing button ' + label);
    return button.trigger('click');
}

beforeEach(() => {
    vi.clearAllMocks();
    api.get.mockImplementation(async (path) => {
        if (path === apiUrl + '/options') return { data: { data: selectedOptions } };
        throw new Error('Unexpected request ' + path);
    });
});

afterEach(() => {
    wrapper?.unmount();
    wrapper = undefined;
    vi.useRealTimers();
});

describe('structured vacancy editor', () => {
    it('saves incomplete form state, links the saved draft and submits the latest revision', async () => {
        vi.useFakeTimers({ toFake: ['setTimeout', 'clearTimeout'] });
        api.post.mockImplementation(async (_path, payload) => ({ data: { data: {
            id: 31, company_id: 2, job_id: null, status: 'draft', revision: 1, form: payload.form, updated_at: '2026-12-09T12:00:00Z',
        } } }));
        api.patch.mockImplementation(async (_path, payload) => ({ data: { data: {
            id: 31, company_id: 2, job_id: null, status: 'draft', revision: 2, form: payload.form, updated_at: '2026-12-09T12:01:00Z',
        } } }));
        const router = await render();
        await wrapper.get('#job-form-title').setValue('Platform engineer');
        expect(wrapper.get('[data-test="job-draft-status"]').text()).toBe('Unsaved changes');

        await vi.advanceTimersByTimeAsync(900);
        await flushPromises();
        expect(api.post).toHaveBeenCalledWith(apiUrl + '/drafts', expect.objectContaining({
            job_id: null, form: expect.objectContaining({ title: 'Platform engineer', category_id: null }),
        }), { params: { company_id: '2' } });
        expect(router.currentRoute.value.query.draft_id).toBe('31');
        expect(wrapper.get('[data-test="job-draft-status"]').text()).toBe('Draft saved');

        await wrapper.get('#job-form-title').setValue('Senior platform engineer');
        await vi.advanceTimersByTimeAsync(900);
        await flushPromises();
        expect(api.patch).toHaveBeenCalledWith(apiUrl + '/drafts/31', expect.objectContaining({
            revision: 1, form: expect.objectContaining({ title: 'Senior platform engineer' }),
        }), { params: { company_id: '2' } });
    });

    it('focuses the first required field when the current step is incomplete', async () => {
        await render();
        await click('Continue');
        await flushPromises();
        expect(wrapper.text()).toContain('Enter a title of at least 3 characters.');
        expect(document.activeElement.id).toBe('job-form-title');
        expect(wrapper.get('[aria-current="step"]').text()).toBe('Vacancy details');
    });

    it('takes server publication errors back to the appropriate step and focuses the invalid editor', async () => {
        const saved = { ...defaults(), title: 'Platform engineer', category_id: 11, job_type_id: 5, career_level: 'senior' };
        api.get.mockImplementation(async (path) => ({ data: { data: path.endsWith('/options') ? selectedOptions : {
            id: 34, company_id: 2, job_id: null, status: 'draft', revision: 3, form: saved, updated_at: '2026-12-09T12:00:00Z',
        } } }));
        api.post.mockRejectedValueOnce({ response: { status: 422, data: { errors: { 'form.description': ['Enter at least 50 characters.'] } } } });

        await render('/employer/jobs/new?company_id=2&draft_id=34');
        await click('Preview');
        await flushPromises();
        await click('Publish vacancy');
        await flushPromises();
        expect(api.post).toHaveBeenCalledWith(apiUrl + '/drafts/34/publish', { revision: 3, intent: 'publish' }, { params: { company_id: '2' } });
        expect(wrapper.get('[aria-current="step"]').text()).toBe('Description');
        expect(wrapper.text()).toContain('Enter at least 50 characters.');
        expect(document.activeElement.id).toBe('job-form-description');
        expect(wrapper.get('#job-form-description').attributes('role')).toBe('textbox');
    });
});
