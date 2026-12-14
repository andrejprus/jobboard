import { nextTick } from 'vue';
import { describe, expect, it, vi } from 'vitest';
import api from '@/api/client';
import EmployerRecordSelect from '@/components/forms/EmployerRecordSelect.vue';
import FormSelect from '@/components/forms/FormSelect.vue';
import { searchDebounceMs } from '@/composables/searchDebounce';
import EmployerApplicationsView from '@/modules/applications/pages/EmployerApplicationsView.vue';
import InterviewForm from '@/modules/interviews/components/InterviewForm.vue';
import TasksView from '@/modules/recruitment/pages/TasksView.vue';
import { deferred, employer, flushPromises, mountPage, respondByUrl } from './helpers';

vi.mock('@/api/client', async original => ({
    ...await original(),
    default: { get: vi.fn(), post: vi.fn() },
}));

const jobs = '/v1/employer/jobs';
const applications = '/v1/employer/applications';
const eligible = '/v1/employer/team/eligible';
const tasks = '/v1/employer/tasks';
const opening = { id: 8, title: 'Developer' };
const another = { id: 92, title: 'Designer' };
const applicant = (id, name, job = opening) => ({ id, candidate: { name }, job });
const page = (data, current = 1, last = 1) => ({
    data, meta: { current_page: current, last_page: last }, links: { next: current < last ? 'next' : null },
});

function field(wrapper, name) {
    return wrapper.get('[data-form-field="' + name + '"]').getComponent(FormSelect);
}

async function search(control, term) {
    control.vm.$emit('search', term);
    await nextTick();
    await vi.advanceTimersByTimeAsync(searchDebounceMs);
    await flushPromises();
}

describe('employer vacancy and application choices', () => {
    it('resolves a linked vacancy outside page one, then applies the numeric ID selected on a later search page', async () => {
        respondByUrl(api.get, {
            [applications]: page([]),
            [jobs]: ({ params }) => !params.search ? page([opening]) : params.page === 1
                ? page([{ id: 10, title: 'Design lead' }], 1, 2) : page([another], 2, 2),
            [jobs + '/70']: { data: { id: 70, title: 'Analyst' } },
        });
        const { wrapper } = await mountPage(EmployerApplicationsView, {
            path: '/employer/candidates?company_id=11&job_id=70', user: employer, attachTo: document.body,
        });
        const selector = field(wrapper, 'job_id');
        const native = selector.get('select');
        expect(native.element.selectedOptions[0].textContent).toBe('Analyst');
        await native.trigger('click');
        await flushPromises();
        const query = selector.get('input[role="combobox"]');
        vi.useFakeTimers();
        await query.setValue('Design');
        expect(query.attributes('aria-busy')).toBe('true');
        expect(native.attributes('aria-busy')).toBe('true');
        await vi.advanceTimersByTimeAsync(searchDebounceMs);
        await flushPromises();
        expect(api.get).toHaveBeenLastCalledWith(jobs, expect.objectContaining({
            params: expect.objectContaining({ company_id: '11', search: 'Design', view: 'management', page: 1 }),
        }));
        expect(selector.props('hasMore')).toBe(true);
        await selector.get('.form-option-panel button').trigger('click');
        await flushPromises();
        expect(selector.props('results').map(option => option.value)).toEqual([10, 92]);
        expect(native.element.value).toBe('70');
        await selector.findAll('[role="option"]').at(-1).trigger('click');
        await flushPromises();
        expect(native.element.selectedOptions[0].textContent).toBe('Designer');
        expect(new FormData(wrapper.get('form').element).get('job_id')).toBe('92');
        expect(api.get.mock.calls.some(([url]) => url === jobs + '/92')).toBe(false);
        await wrapper.get('form').trigger('submit');
        await flushPromises();
        expect(api.get).toHaveBeenLastCalledWith(applications, expect.objectContaining({
            params: expect.objectContaining({ company_id: '11', job_id: 92 }),
        }));
    });

    it('keeps the selected ID through empty results and retries only the failed application page', async () => {
        let attempts = 0;
        const late = deferred();
        api.get.mockImplementation(async (url, { params }) => {
            if (!params.search) return { data: page([applicant(14, 'Selected')]) };
            if (params.search === 'Old') return late.promise;
            if (params.search === 'Empty') return { data: page([]) };
            if (params.page === 1) return { data: page([applicant(27, 'Alex')], 1, 2) };
            if (++attempts === 1) throw new Error('Second page interrupted');
            return { data: page([applicant(28, 'Ali')], 2, 2) };
        });
        const { wrapper } = await mountPage(EmployerRecordSelect, {
            path: '/employer/calendar?company_id=11', user: employer, attachTo: document.body,
            props: { kind: 'application', modelValue: 14, placeholder: 'Choose an application' },
        });
        const native = wrapper.get('select');
        await native.trigger('keydown', { key: 'Enter' });
        await flushPromises();
        const query = wrapper.get('input[role="combobox"]');
        const names = () => wrapper.findAll('[role="option"]').map(option => option.text());
        vi.useFakeTimers();
        await query.setValue('Old');
        await vi.advanceTimersByTimeAsync(searchDebounceMs);
        await query.setValue('Empty');
        await vi.advanceTimersByTimeAsync(searchDebounceMs);
        late.resolve({ data: page([applicant(31, 'Old')]) });
        await flushPromises();
        expect(names()).toEqual([]);
        expect(wrapper.get('[role="status"]').text()).toBe('No matching options.');
        expect(native.element.value).toBe('14');
        await query.setValue('Al');
        await vi.advanceTimersByTimeAsync(searchDebounceMs);
        await flushPromises();
        await wrapper.get('.form-option-panel button').trigger('click');
        await flushPromises();
        expect(names()).toEqual(['Alex · Developer']);
        expect(native.element.value).toBe('14');
        await wrapper.get('[data-input-action="refresh"]').trigger('click');
        await flushPromises();
        expect(api.get.mock.calls.filter(([, { params }]) => params.search === 'Al').map(([, { params }]) => params.page)).toEqual([1, 2, 2]);
        expect(names()).toEqual(['Alex · Developer', 'Ali · Developer']);
        await query.trigger('keydown', { key: 'ArrowDown' });
        await query.trigger('keydown', { key: 'Enter' });
        expect(wrapper.emitted('update:modelValue')).toEqual([[28]]);
        expect(document.activeElement).toBe(native.element);
    });

    it('allows paging without a term and searches applicants within the task vacancy before posting numeric IDs', async () => {
        respondByUrl(api.get, {
            [tasks]: page([]),
            [jobs]: ({ params }) => params.page === 2 ? page([another], 2, 2) : page([opening], 1, 2),
            [eligible]: page([]),
            [applications]: ({ params }) => params.search ? page([applicant(96, 'Kris', another)]) : page([]),
        });
        api.post.mockResolvedValue({ data: {} });
        const { wrapper } = await mountPage(TasksView, {
            path: '/employer/tasks?company_id=11', user: employer, stubs: { FormRichTextEditor: true },
        });
        const vacancy = field(wrapper, 'job_id');
        vacancy.vm.$emit('more');
        await flushPromises();
        await vacancy.get('select').setValue('92');
        await flushPromises();
        const application = field(wrapper, 'application_id');
        vi.useFakeTimers();
        await search(application, 'Kris');
        expect(api.get).toHaveBeenLastCalledWith(applications, expect.objectContaining({
            params: expect.objectContaining({ company_id: '11', search: 'Kris', page: 1, job_id: 92 }),
        }));
        await application.get('select').setValue('96');
        application.vm.$emit('close');
        await wrapper.get('input[name=title]').setValue('Prepare offer');
        await wrapper.get('.ui-editor-form').trigger('submit');
        await flushPromises();
        expect(api.post).toHaveBeenCalledWith(tasks, expect.objectContaining({ job_id: 92, application_id: 96 }), expect.anything());
    });

    it('does not send an unfinished private search to a new company or display responses from a previous user', async () => {
        const stale = deferred();
        const second = deferred();
        api.get.mockImplementation(async (url, { params }) => {
            if (params.search === 'Private') return stale.promise;
            if (params.search === 'Second') return second.promise;
            return { data: page([applicant(37, 'Company ' + params.company_id)]) };
        });
        const { wrapper, router, auth } = await mountPage(EmployerRecordSelect, {
            path: '/employer/tasks?company_id=11', user: employer, props: { kind: 'application', modelValue: '' },
        });
        vi.useFakeTimers();
        const before = wrapper.getComponent(FormSelect);
        await search(before, 'Private');
        const old = api.get.mock.calls.at(-1)[1];
        expect(old.params.search).toBe('Private');
        before.vm.$emit('search', 'Another private name');
        await router.push('/employer/tasks?company_id=12');
        await vi.advanceTimersByTimeAsync(searchDebounceMs);
        stale.resolve({ data: page([applicant(65, 'Private')]) });
        await flushPromises();
        expect(old.signal.aborted).toBe(true);
        expect(api.get.mock.calls.filter(([, { params }]) => params.company_id === '12').map(([, { params }]) => params.search)).toEqual([undefined]);
        expect(wrapper.text()).toContain('Company 12');
        expect(wrapper.text()).not.toContain('Company 11');
        expect(wrapper.text()).not.toContain('Private');
        await search(wrapper.getComponent(FormSelect), 'Second');
        const previousUser = api.get.mock.calls.at(-1)[1];
        auth.setUser({ ...employer, id: 8 });
        await nextTick();
        second.resolve({ data: page([applicant(82, 'Second')]) });
        await flushPromises();
        expect(previousUser.signal.aborted).toBe(true);
        expect(wrapper.text()).not.toContain('Second');
    });

    it('clears task dependencies before requesting data for another company', async () => {
        respondByUrl(api.get, {
            [tasks]: page([]),
            [jobs]: ({ params }) => page(params.company_id === '11' ? [opening] : [another]),
            [eligible]: page([{ id: 21, name: 'Team member' }]),
            [applications]: page([applicant(96, 'Kris')]),
        });
        const { wrapper, router } = await mountPage(TasksView, {
            path: '/employer/tasks?company_id=11', user: employer, stubs: { FormRichTextEditor: true },
        });
        await wrapper.get('select[name=job_id]').setValue('8');
        await flushPromises();
        await wrapper.get('select[name=application_id]').setValue('96');
        await wrapper.get('select[name=assigned_to]').setValue('21');
        expect(wrapper.text()).toContain('Kris');
        await router.push('/employer/tasks?company_id=12');
        await flushPromises();
        expect(wrapper.text()).not.toContain('Kris');
        expect(wrapper.find('select[name=application_id]').exists()).toBe(false);
        expect(wrapper.find('select[name=assigned_to]').exists()).toBe(false);
        expect(wrapper.get('select[name=job_id]').text()).toContain('Designer');
        const changed = api.get.mock.calls.filter(([, { params }]) => params.company_id === '12');
        expect(changed.map(([url]) => url)).toEqual([tasks, jobs]);
    });

    it('uses the selected off-page application to load interviewers and retries a failed search without clearing the selection', async () => {
        let retry = false;
        respondByUrl(api.get, {
            [applications]: ({ params }) => {
                if (!params.search) return page([]);
                if (!retry) throw new Error('Temporary failure');
                return page([applicant(29, 'Kai', another)]);
            },
            [applications + '/57']: { data: applicant(57, 'Alex') },
            [eligible]: page([]),
        });
        const { wrapper } = await mountPage(InterviewForm, {
            path: '/employer/calendar?company_id=11', user: employer, stubs: { RichEditor: true },
            props: { applicationId: 57, interview: null, saving: false, errors: {} },
        });
        const control = field(wrapper, 'application_id');
        const native = control.get('select');
        expect(native.element.selectedOptions[0].textContent).toBe('Alex · Developer');
        expect(api.get).toHaveBeenCalledWith(eligible, expect.objectContaining({
            params: { company_id: '11', job_id: 8, ability: 'applications.view' },
        }));
        vi.useFakeTimers();
        await search(control, 'Kai');
        expect(control.props('optionsFailed')).toBe(true);
        expect(native.element.value).toBe('57');
        retry = true;
        control.vm.$emit('retry');
        await flushPromises();
        expect(control.props('optionsFailed')).toBe(false);
        expect(control.props('results').map(option => option.value)).toEqual([29]);
        await native.setValue('29');
        control.vm.$emit('close');
        await flushPromises();
        expect(native.element.selectedOptions[0].textContent).toBe('Kai · Designer');
        expect(api.get).toHaveBeenLastCalledWith(eligible, expect.objectContaining({
            params: { company_id: '11', job_id: 92, ability: 'applications.view' },
        }));
    });
});
