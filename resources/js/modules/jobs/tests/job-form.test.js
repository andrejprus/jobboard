import { createPinia } from 'pinia';
import { fixtureQueryPlugin } from '../../../../../tests/js/helpers';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';
import { h } from 'vue';
import { createMemoryHistory, createRouter, RouterView } from 'vue-router';
import api from '@/api/client';
import { useAuthStore } from '@/stores/auth';
import JobFormView from '@/modules/jobs/pages/JobFormView.vue';
import { jobReferences } from '@/modules/jobs/utils/jobReferences';
import { defaults, validateStep } from '@/modules/jobs/schemas/jobFormFields';

vi.mock('@/api/client', async (original) => ({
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
        experience_levels: [{ code: 'senior', name: 'Senior' }], benefits: [],
    },
    departments: [], recruiters: [], career_levels: ['senior'], priorities: ['normal'],
    salary_periods: ['monthly'], salary_bases: ['gross'], contact_visibilities: ['hidden', 'public'],
    question_types: ['text', 'textarea', 'number', 'boolean', 'single', 'multiple'],
};

const apiUrl = '/v1/employer/job-form';
const landing = { render: () => h('p', 'Vacancy published') };
let wrapper;

async function render(path = '/employer/jobs/new?company_id=2', user = null) {
    const router = createRouter({ history: createMemoryHistory(), routes: [
        { path: '/employer/jobs/new', component: JobFormView },
        { path: '/employer/jobs/:id/edit', component: JobFormView },
        { path: '/employer/jobs/:id', component: landing },
        { path: '/employer/jobs/drafts', component: landing },
    ] });
    await router.push(path);
    await router.isReady();
    const pinia = createPinia();
    useAuthStore(pinia).setUser(user);
    wrapper = mount({ render: () => h(RouterView) }, { global: { plugins: [router, pinia, fixtureQueryPlugin()] }, attachTo: document.body });
    await flushPromises();

    return router;
}

function click(label) {
    const button = wrapper.findAll('button').find((candidate) => (candidate.attributes('aria-label') ?? candidate.text()) === label);
    if (!button) throw new Error('Missing button ' + label);
    return button.trigger('click');
}

async function respondToAlert(accept) {
    await flushPromises();
    const dialog = document.querySelector('[role="alertdialog"]');
    expect(dialog).toBeTruthy();
    dialog.querySelector(accept ? 'footer button:last-child' : 'footer button:first-child').click();
    await flushPromises();
}

function statusOf(step) {
    return wrapper.get('#' + step.attributes('aria-describedby'));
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
    it('saves one atomic numeric branch and keeps downstream selections until the branch changes', async () => {
        vi.useFakeTimers({ toFake: ['setTimeout', 'clearTimeout'] });
        const previous = {
            ...defaults(), title: 'Engineer', category_id: 11, subcategory_id: 27,
            profession_id: 45, specialization_id: 52, additional_category_ids: [14],
        };
        const record = { id: 32, company_id: 2, job_id: 42, status: 'draft', revision: 1, form: previous };
        const categories = [
            { id: 11, registry_id: 101, name: 'Engineering' },
            { id: 12, registry_id: 102, name: 'Architecture' },
            { id: 14, registry_id: 104, name: 'Planning' },
        ];
        const branches = [
            { id: 27, category_id: 11, parent_id: 101, name: 'Electrical' },
            { id: 28, category_id: 12, parent_id: 102, name: 'Building' },
        ];
        const options = { ...selectedOptions, references: { ...selectedOptions.references, categories } };
        const page = (data) => ({ data: { data, meta: { current_page: 1, last_page: 1, total: data.length } } });
        api.get.mockImplementation(async (path, { params } = {}) => {
            if (path === apiUrl + '/options') return { data: { data: options } };
            if (path.endsWith('/jobs/42')) return { data: { data: record } };
            if (path.endsWith('/references/categories')) return page(categories);
            if (path.endsWith('/references/subcategories')) return page(branches.filter(row => !params.parent_id || row.parent_id === params.parent_id));
            if (path.startsWith('/v1/public/references/')) return { data: { data: [] } };
            throw new Error('Unexpected request ' + path);
        });
        api.patch.mockImplementation(async (_path, payload) => ({ data: { data: { ...record, form: payload.form, revision: 2 } } }));
        await render('/employer/jobs/42/edit?company_id=2');
        const open = async (field) => {
            await wrapper.get('#job-form-' + field).trigger('click');
            await vi.dynamicImportSettled();
            await vi.advanceTimersByTimeAsync(1);
            return document.querySelector('[data-test="occupation-filter-dialog"]').closest('dialog');
        };
        expect(wrapper.get('#job-form-category_id').text()).toBe('Engineering');
        expect(wrapper.get('#job-form-subcategory_id').text()).toBe('Electrical');
        expect(wrapper.get('#job-form-additional_category_ids').text()).toBe('Planning');
        const unchanged = await open('category_id');
        expect(unchanged.querySelector('[data-occupation-id="11"]').checked).toBe(true);
        unchanged.querySelector('[data-test="occupation-filter-apply"]').click();
        await vi.advanceTimersByTimeAsync(900);
        expect(api.patch).not.toHaveBeenCalled();
        const dialog = await open('subcategory_id');
        dialog.querySelector('[data-occupation-id="12"]').closest('[data-occupation-kind]').querySelector('button').click();
        await flushPromises();
        dialog.querySelector('[data-occupation-id="28"]').click();
        await flushPromises();
        expect(dialog.querySelector('[data-occupation-id="12"]').checked).toBe(true);
        dialog.querySelector('[data-test="occupation-filter-apply"]').click();
        await vi.advanceTimersByTimeAsync(900);
        expect(api.patch).toHaveBeenCalledTimes(1);
        expect(api.patch.mock.calls[0][1].form).toMatchObject({
            category_id: 12, subcategory_id: 28, profession_id: null,
            specialization_id: null, additional_category_ids: [],
        });
    });

    it('offers only companies where the employer can create a vacancy and reloads the company scope', async () => {
        const second = { id: 8, name: 'Research company' };
        api.get.mockImplementation(async (path, { params } = {}) => {
            if (path === '/v1/employer/companies') return { data: { data: [
                { ...selectedOptions.company, can_create_jobs: true },
                { ...second, can_create_jobs: true },
                { id: 10, name: 'View only', can_create_jobs: false },
            ] } };
            const company = Number(params?.company_id) === second.id ? second : selectedOptions.company;
            return { data: { data: { ...selectedOptions, company } } };
        });

        const router = await render('/employer/jobs/new?company_id=2', { id: 1, role: 'employer' });
        await vi.dynamicImportSettled();
        await flushPromises();
        const company = wrapper.get('#job-form-company_id');
        const available = company.findAll('option').map((entry) => entry.text());
        expect(available).toContain('Research company');
        expect(available).not.toContain('View only');
        await company.setValue('8');
        await flushPromises();
        expect(router.currentRoute.value.query.company_id).toBe('8');
        expect(api.get).toHaveBeenLastCalledWith(apiUrl + '/options', expect.objectContaining({ params: { company_id: '8' } }));
        expect(wrapper.get('#job-form-company_id').element.value).toBe('8');
    });

    it('validates an edited title before advancing while leaving untouched fields quiet', async () => {
        await render('/employer/jobs/new');
        const title = wrapper.get('#job-form-title');
        expect(title.attributes('aria-invalid')).not.toBe('true');
        await title.setValue('ab');
        expect(title.attributes('aria-invalid')).toBe('true');
        expect(wrapper.get('#job-form-category_id').attributes('aria-invalid')).not.toBe('true');
        await title.setValue('Engineer');
        expect(title.attributes('aria-invalid')).not.toBe('true');
        await title.setValue('');
        expect(title.attributes('aria-invalid')).toBe('true');
    });

    it('resolves every selected skill and certification across reference pages and ignores duplicates', async () => {
        const ids = Array.from({ length: 63 }, (_, index) => index + 1);
        api.get.mockImplementation(async (_, { params }) => ({
            data: { data: params.ids.map(id => ({ id, name: String(id) })) },
        }));
        for (const kind of ['skills', 'certifications']) {
            api.get.mockClear();
            const rows = await jobReferences(kind, [...ids, 1], 'en', new AbortController().signal);
            expect(rows.map(row => row.id)).toEqual(ids);
            expect(api.get.mock.calls.map(([, { params }]) => params.ids.length)).toEqual([20, 20, 20, 3]);
        }
    });

    it('reports the description step bounds without dropping the entered text', () => {
        const form = {
            ...defaults(), summary: 'š'.repeat(501),
            responsibilities: Array.from({ length: 51 }, (_, index) => String(index)),
            preferred_qualifications: ['a'.repeat(501)],
            hiring_process: 'a'.repeat(5001),
        };
        const messages = validateStep('description', form, (key) => key);
        expect(messages).toHaveProperty('summary');
        expect(messages).not.toHaveProperty('responsibilities');
        expect(messages).toHaveProperty(['preferred_qualifications.0']);
        expect(messages).toHaveProperty('hiring_process_document');
        expect(form.summary).toHaveLength(501);
        expect(form.responsibilities).toHaveLength(51);
    });

    it('keeps saved selections and adds the next page of company options', async () => {
        const options = { ...selectedOptions, departments: [], recruiters: [], next_page: 2 };
        const department = { id: 501, name: 'Research' };
        const recruiter = { id: 601, name: 'Hiring Lead' };
        api.get.mockImplementation(async (path, { params }) => {
            if (path.endsWith('/jobs/42')) return { data: { data: {
                job_id: 42, form: { ...defaults(), department_id: department.id, recruiter_id: recruiter.id },
            } } };
            if (params.page === 2) return { data: { data: {
                departments: [department, { id: 502, name: 'Development' }], recruiters: [recruiter],
            } } };
            if (params.department_id) return { data: { data: { ...options, selected_department: department, selected_recruiter: recruiter } } };
            return { data: { data: options } };
        });

        await render('/employer/jobs/42/edit?company_id=2');
        expect(wrapper.get('#job-form-department_id').element.value).toBe('501');
        expect(wrapper.get('#job-form-recruiter_id').element.value).toBe('601');
        await click('Load more departments and recruiters');
        await flushPromises();
        const choices = wrapper.findAll('#job-form-department_id option').map((option) => option.text());
        expect(choices.filter((choice) => choice === 'Research')).toHaveLength(1);
        expect(choices).toContain('Development');
        expect(wrapper.text()).not.toContain('Load more departments and recruiters');
    });

    it('saves incomplete form state, links the saved draft and submits the latest revision', async () => {
        vi.useFakeTimers({ toFake: ['setTimeout', 'clearTimeout'] });
        api.post.mockImplementation(async (_path, payload) => ({ data: { data: {
            id: 31, company_id: 2, job_id: null, status: 'draft', revision: 1, form: payload.form, updated_at: '2026-12-09T12:00:00Z',
        } } }));
        api.patch.mockImplementation(async (_path, payload) => ({ data: { data: {
            id: 31, company_id: 2, job_id: null, status: 'draft', revision: 2, form: payload.form, updated_at: '2026-12-09T12:01:00Z',
        } } }));
        const router = await render('/employer/jobs/new');
        await wrapper.get('#job-form-title').setValue('Platform engineer');
        expect(wrapper.get('[data-test="job-draft-status"]').text()).toBe('Unsaved changes');

        await vi.advanceTimersByTimeAsync(900);
        await flushPromises();
        expect(api.post).toHaveBeenCalledWith(apiUrl + '/drafts', expect.objectContaining({
            job_id: null, form: expect.objectContaining({ title: 'Platform engineer', category_id: null, work_mode: 'office' }),
        }), { params: { company_id: '2' } });
        expect(router.currentRoute.value.query.draft_id).toBe('31');
        expect(router.currentRoute.value.query.company_id).toBe('2');
        expect(wrapper.get('[data-editor-mode]').attributes('data-editor-mode')).toBe('creation');
        expect(wrapper.get('[data-test="job-draft-status"]').text()).toBe('Draft saved');
        expect(wrapper.get('[data-test="job-draft-saved-at"]').attributes('datetime')).toBe('2026-12-09T12:00:00Z');
        expect(statusOf(wrapper.get('[aria-current="step"]')).find('[data-section-state="saved"]').exists()).toBe(true);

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
        const step = wrapper.get('[aria-current="step"]');
        expect(step.attributes('aria-label')).toBe('Vacancy details');
        expect(statusOf(step).text()).toMatch(/4$/);
        await wrapper.get('#job-form-title').setValue('Platform engineer');
        expect(statusOf(step).text()).toMatch(/3$/);
    });

    it('opens a selected section of an incomplete draft while the sequential action checks the current section', async () => {
        await render();
        await click('Description');
        await flushPromises();
        expect(wrapper.get('[aria-current="step"]').attributes('aria-label')).toBe('Description');
        expect(document.activeElement.getAttribute('aria-labelledby')).toBe(wrapper.get('[aria-current="step"]').attributes('id'));
        await click('Continue');
        await flushPromises();
        await vi.waitFor(() => expect(document.activeElement.id).toBe('job-form-description'));
        expect(statusOf(wrapper.get('[aria-current="step"]')).find('[data-section-state="errors"]').exists()).toBe(true);

        await click('Vacancy details');
        expect(statusOf(wrapper.get('button[aria-label="Description"]')).find('[data-section-state="errors"]').exists()).toBe(true);
    });

    it('keeps unsaved input after an optimistic revision conflict and reloads only with confirmation', async () => {
        vi.useFakeTimers({ toFake: ['setTimeout', 'clearTimeout'] });
        let current = { id: 36, company_id: 2, job_id: null, status: 'draft', revision: 3, form: { ...defaults(), title: 'Initial engineer' } };
        api.get.mockImplementation(async (path) => ({ data: { data: path.endsWith('/options') ? selectedOptions : current } }));
        api.patch.mockRejectedValueOnce({ response: { status: 409, data: { message: 'Draft revision changed.' } } });

        await render('/employer/jobs/new?company_id=2&draft_id=36');
        current = { ...current, revision: 4, form: { ...current.form, title: 'Colleague change' } };
        const title = wrapper.get('#job-form-title');
        await title.setValue('My first edit');
        await vi.advanceTimersByTimeAsync(900);
        await title.setValue('My newer edit');
        await vi.advanceTimersByTimeAsync(900);
        expect(api.patch).toHaveBeenCalledTimes(1);
        expect(wrapper.get('[data-test="job-draft-conflict"]').text()).toContain('Draft revision changed.');

        const reload = wrapper.get('[data-test="job-draft-reload"]');
        await reload.trigger('click');
        await respondToAlert(false);
        expect(title.element.value).toBe('My newer edit');
        await reload.trigger('click');
        expect(title.element.value).toBe('My newer edit');
        await respondToAlert(true);
        expect(wrapper.get('#job-form-title').element.value).toBe('Colleague change');
    });

    it('never overwrites a newer reused draft when its first response did not reach the editor', async () => {
        vi.useFakeTimers({ toFake: ['setTimeout', 'clearTimeout'] });
        const record = { id: 37, company_id: 2, job_id: null, status: 'draft', revision: 2, reused: true,
            form: { ...defaults(), title: 'Saved in another editor' } };
        api.post.mockResolvedValueOnce({ data: { data: record } });
        const router = await render('/employer/jobs/new');
        const title = wrapper.get('#job-form-title');
        await title.setValue('Local copy to recover');
        await vi.advanceTimersByTimeAsync(900);
        await flushPromises();

        expect(router.currentRoute.value.query.draft_id).toBe('37');
        expect(title.element.value).toBe('Local copy to recover');
        expect(api.patch).not.toHaveBeenCalled();
        expect(wrapper.get('[data-test="job-draft-reload"]').exists()).toBe(true);
    });

    it('keeps unsaved input when the user cancels switching the editor company', async () => {
        const router = await render();
        await wrapper.get('#job-form-title').setValue('Unsaved title');
        const switching = router.push('/employer/jobs/new?company_id=3');
        await respondToAlert(false);
        await switching;
        expect(router.currentRoute.value.query.company_id).toBe('2');
        expect(wrapper.get('#job-form-title').element.value).toBe('Unsaved title');
    });

    it('pauses autosave while a route decision is open and resumes it on cancellation', async () => {
        vi.useFakeTimers({ toFake: ['setTimeout', 'clearTimeout'] });
        const router = await render();
        api.post.mockResolvedValueOnce({ data: { data: { id: 76, revision: 1, status: 'draft' } } });
        await wrapper.get('#job-form-title').setValue('Pending edit');
        const leaving = router.push('/employer/jobs/drafts');
        await flushPromises();
        await vi.advanceTimersByTimeAsync(1000);
        expect(api.post).not.toHaveBeenCalled();
        await respondToAlert(false);
        await leaving;
        await vi.advanceTimersByTimeAsync(1000);
        await flushPromises();
        expect(api.post).toHaveBeenCalledOnce();
        expect(router.currentRoute.value.query.draft_id).toBe('76');
        expect(document.querySelector('[role="alertdialog"]')).toBeNull();
    });

    it('serializes changes made during an autosave before publishing the latest revision', async () => {
        vi.useFakeTimers({ toFake: ['setTimeout', 'clearTimeout'] });
        const saved = { ...defaults(), title: 'Initial engineer', category_id: 11, job_type_id: 5, career_level: 'senior' };
        const record = { id: 35, job_id: null, status: 'draft', revision: 3, form: saved };
        api.get.mockImplementation(async (path) => ({ data: { data: path.endsWith('/options') ? selectedOptions : record } }));
        let finishFirstSave;
        api.patch.mockImplementationOnce((_path, payload) => new Promise((resolve) => {
            finishFirstSave = () => resolve({ data: { data: { ...record, form: payload.form, revision: 4 } } });
        }));
        api.patch.mockImplementation(async (_path, payload) => ({ data: { data: { ...record, form: payload.form, revision: 5 } } }));
        api.post.mockResolvedValueOnce({ data: { data: { ...record, status: 'published', revision: 5, published_job: { id: 42 } } } });

        await render('/employer/jobs/new?company_id=2&draft_id=35');
        await wrapper.get('#job-form-title').setValue('Intermediate engineer');
        await vi.advanceTimersByTimeAsync(900);
        expect(api.patch).toHaveBeenCalledTimes(1);
        await wrapper.get('#job-form-title').setValue('Final engineer');
        await click('Preview');
        await vi.advanceTimersByTimeAsync(900);
        await click('Publish vacancy');
        expect(api.post).not.toHaveBeenCalled();
        finishFirstSave();
        await flushPromises();
        expect(api.patch).toHaveBeenCalledTimes(2);
        expect(api.patch.mock.calls[1][1]).toMatchObject({ revision: 4, form: { title: 'Final engineer' } });
        expect(api.post).toHaveBeenCalledWith(apiUrl + '/drafts/35/publish', { revision: 5, intent: 'publish' }, { params: { company_id: '2' } });
    });

    it('takes server publication errors back to the appropriate step and focuses the invalid editor', async () => {
        const saved = { ...defaults(), title: 'Platform engineer', category_id: 11, job_type_id: 5, career_level: 'senior' };
        api.get.mockImplementation(async (path) => ({ data: { data: path.endsWith('/options') ? selectedOptions : {
            id: 34, company_id: 2, job_id: null, status: 'draft', revision: 3, form: saved, updated_at: '2026-12-09T12:00:00Z',
        } } }));
        api.post.mockRejectedValueOnce({ response: { status: 422, data: { errors: {
            'form.description': ['Enter at least 50 characters.'],
            'form.contact.email': ['Enter a valid contact email.'],
        } } } });

        await render('/employer/jobs/new?company_id=2&draft_id=34');
        await click('Preview');
        await flushPromises();
        await click('Publish vacancy');
        await flushPromises();
        expect(api.post).toHaveBeenCalledWith(apiUrl + '/drafts/34/publish', { revision: 3, intent: 'publish' }, { params: { company_id: '2' } });
        expect(wrapper.get('[aria-current="step"]').attributes('aria-label')).toBe('Description');
        expect(wrapper.text()).toContain('Enter at least 50 characters.');
        await vi.waitFor(() => expect(document.activeElement.id).toBe('job-form-description'));
        expect(wrapper.get('#job-form-description').attributes('role')).toBe('textbox');
        const summary = wrapper.get('#job-form-error-summary');
        const contactIssue = summary.findAll('button').find((button) => button.text() === 'Enter a valid contact email.');
        expect(contactIssue).toBeDefined();
        await contactIssue.trigger('click');
        await flushPromises();
        expect(document.activeElement.id).toBe('job-form-contact-email');
    });
});
