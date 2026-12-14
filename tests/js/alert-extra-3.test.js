import { mount } from '@vue/test-utils';
import { createPinia } from 'pinia';
import { describe, expect, it, vi } from 'vitest';
import { RouterView } from 'vue-router';
import api from '@/api/client';
import ApplicationView from '@/modules/applications/pages/ApplicationView.vue';
import CalendarView from '@/modules/interviews/pages/CalendarView.vue';
import ScorecardPanel from '@/modules/recruitment/components/ScorecardPanel.vue';
import TasksView from '@/modules/recruitment/pages/TasksView.vue';
import { useAuthStore } from '@/stores/auth';
import { deferred, employer, fixtureQueryPlugin, flushPromises, httpError, makeRouter, respondByUrl } from './helpers';

vi.mock('@/api/client', async original => ({
    ...await original(),
    default: { getUri: ({ url }) => url, get: vi.fn(), post: vi.fn(), put: vi.fn(), patch: vi.fn() },
}));

const stubs = { RecruitmentDocuments: true, FormRichTextEditor: true, RichEditor: true };
const dialog = () => document.querySelector('[role="alertdialog"][open]');
const protectedDraft = () => !window.dispatchEvent(new Event('beforeunload', { cancelable: true }));
const tasks = [
    { id: 1, title: 'Check references', priority: 'normal', status: 'open' },
    { id: 2, title: 'Book meeting room', priority: 'high', status: 'open' },
];
const interview = {
    id: 4, title: 'First meeting', status: 'invited', application_id: 3, interview_type: 'online',
    timezone: 'Europe/Vilnius', meeting_url: 'https://meet.example/interview', interviewers: [],
    starts_at: '2096-08-03T08:30:00Z', ends_at: '2096-08-03T09:30:00Z',
};

async function openPage(page, component, params = {}, responses = {}) {
    respondByUrl(api.get, {
        '/v1/employer/jobs': { data: [] },
        '/v1/employer/tasks': { data: tasks },
        '/v1/employer/interviews': { data: [interview], meta: { can_manage: true } },
        '/v1/employer/applications': { data: [{ id: 3, job: { id: 5, title: 'Accountant' }, candidate: { name: 'Sam' } }] },
        ...responses,
    });
    const pinia = createPinia();
    useAuthStore(pinia).setUser(structuredClone(employer));
    const router = makeRouter();
    const name = 'employer.' + page;
    const { path } = router.resolve({ name, params }).matched.at(-1);
    router.addRoute({ name, path, component });
    await router.push({ name, params, query: { company_id: '11' } });
    const wrapper = mount(RouterView, { attachTo: document.body, global: { plugins: [pinia, router, fixtureQueryPlugin()], stubs } });
    await flushPromises();
    return { wrapper, router };
}

async function click(wrapper, label) {
    await wrapper.findAll('button').find(button => button.text() === label).trigger('click');
    await flushPromises();
}

async function decide(accept) {
    await flushPromises();
    expect(document.querySelectorAll('[role="alertdialog"][open]')).toHaveLength(1);
    dialog().querySelector(accept ? 'footer button:last-child' : '[data-autofocus]').click();
    await flushPromises();
    expect(dialog()).toBeNull();
}

describe('recruitment tasks', () => {
    it('confirms replacement and cancellation of edited tasks only while values differ', async () => {
        const { wrapper } = await openPage('tasks', TasksView);
        const title = () => wrapper.get('input[name=title]');
        await title().setValue('Draft');
        await click(wrapper, tasks[0].title);
        await decide(false);
        expect(title().element.value).toBe('Draft');
        await click(wrapper, tasks[0].title);
        await decide(true);
        expect(title().element.value).toBe(tasks[0].title);
        expect(protectedDraft()).toBe(false);
        await wrapper.get('select[name=priority]').setValue('high');
        await click(wrapper, 'Cancel');
        await decide(false);
        expect(wrapper.get('select[name=priority]').element.value).toBe('high');
        await wrapper.get('select[name=priority]').setValue('normal');
        await click(wrapper, tasks[1].title);
        expect(title().element.value).toBe(tasks[1].title);
        expect(dialog()).toBeNull();
        expect(api.patch).not.toHaveBeenCalled();
    });

    it('protects failed saves, keeps the company on cancellation and clears the editor after a confirmed change', async () => {
        const { wrapper, router } = await openPage('tasks', TasksView);
        api.patch.mockRejectedValueOnce(httpError(422, { errors: { title: ['Check this title'] } }));
        await click(wrapper, tasks[0].title);
        await wrapper.get('input[name=title]').setValue('Revised title');
        await wrapper.get('.ui-editor-form').trigger('submit');
        await flushPromises();
        expect(api.patch).toHaveBeenCalledOnce();
        const change = () => router.push({ query: { company_id: '12' } });
        const cancelled = change();
        await decide(false);
        await cancelled;
        expect(router.currentRoute.value.query.company_id).toBe('11');
        expect(wrapper.text()).toContain('Check this title');
        expect(wrapper.get('input[name=title]').element.value).toBe('Revised title');
        const accepted = change();
        await decide(true);
        await accepted;
        expect(router.currentRoute.value.query.company_id).toBe('12');
        expect(wrapper.get('input[name=title]').element.value).toBe('');
        expect(wrapper.text()).not.toContain('Check this title');
        expect(protectedDraft()).toBe(false);
    });

    it('dismisses the pending task decision when the signed-in user changes', async () => {
        const { wrapper } = await openPage('tasks', TasksView);
        await wrapper.get('input[name=title]').setValue('Private draft');
        await click(wrapper, tasks[0].title);
        expect(dialog()).not.toBeNull();
        useAuthStore().setUser({ ...employer, id: 8 });
        await flushPromises();
        expect(dialog()).toBeNull();
        expect(wrapper.get('input[name=title]').element.value).toBe('');
        expect(protectedDraft()).toBe(false);
    });
});

describe('interview editor', () => {
    it('keeps unsent invitations through filters and cancelled navigation, then guards rescheduling and discard', async () => {
        const { wrapper, router } = await openPage('interviews', CalendarView);
        const title = () => wrapper.get('#interview-title');
        await title().setValue('Invitation draft');
        await wrapper.get('input[type=checkbox]').setValue(true);
        await flushPromises();
        expect(title().element.value).toBe('Invitation draft');
        expect(dialog()).toBeNull();
        const change = router.push({ query: { company_id: '11', application_id: '3' } });
        await decide(false);
        await change;
        expect(router.currentRoute.value.query.application_id).toBeUndefined();
        await click(wrapper, 'Reschedule');
        await decide(false);
        expect(title().element.value).toBe('Invitation draft');
        await click(wrapper, 'Reschedule');
        await decide(true);
        expect(title().element.value).toBe(interview.title);
        expect(protectedDraft()).toBe(false);
        await title().setValue('Revised meeting');
        await click(wrapper, 'Discard');
        await decide(false);
        expect(title().element.value).toBe('Revised meeting');
        await click(wrapper, 'Discard');
        await decide(true);
        expect(title().element.value).toBe('');
        expect(api.patch).not.toHaveBeenCalled();
        expect(api.post).not.toHaveBeenCalled();
    });

    it('uses the single status prompt to disclose loss of changes and clears drafts only on success', async () => {
        const { wrapper } = await openPage('interviews', CalendarView);
        await click(wrapper, 'Reschedule');
        await wrapper.get('#interview-title').setValue('Revised meeting');
        await click(wrapper, 'Cancel interview');
        expect(dialog().textContent).toContain('unsaved changes');
        await decide(false);
        expect(wrapper.get('#interview-title').element.value).toBe('Revised meeting');
        expect(api.patch).not.toHaveBeenCalled();
        api.patch.mockResolvedValueOnce({ data: { data: {} } });
        await click(wrapper, 'Cancel interview');
        await decide(true);
        expect(api.patch).toHaveBeenCalledWith('/v1/employer/interviews/4', { status: 'cancelled' }, expect.anything());
        expect(protectedDraft()).toBe(false);
        expect(wrapper.get('#interview-title').element.value).toBe('');
    });

    it('blocks leaving until a write completes and accepts departure without another prompt after save', async () => {
        const { wrapper, router } = await openPage('interviews', CalendarView);
        const pending = deferred();
        api.patch.mockReturnValueOnce(pending.promise);
        await click(wrapper, 'Reschedule');
        await wrapper.get('#interview-title').setValue('Second meeting');
        await wrapper.findAll('form').find(form => form.find('#interview-title').exists()).trigger('submit');
        await flushPromises();
        expect(api.patch).toHaveBeenCalledOnce();
        await router.push({ name: 'home' });
        expect(router.currentRoute.value.name).toBe('employer.interviews');
        expect(dialog()).toBeNull();
        pending.resolve({ data: { data: {} } });
        await flushPromises();
        expect(protectedDraft()).toBe(false);
        await router.push({ name: 'home' });
        expect(router.currentRoute.value.name).toBe('home');
    });

    it('never restores drafts into a different permission context', async () => {
        const { wrapper } = await openPage('interviews', CalendarView);
        await wrapper.get('#interview-title').setValue('Private draft');
        api.get.mockResolvedValueOnce({ data: { data: [], meta: { can_manage: false } } });
        await wrapper.get('input[type=checkbox]').setValue(true);
        await flushPromises();
        expect(wrapper.find('#interview-title').exists()).toBe(false);
        expect(protectedDraft()).toBe(false);
        await wrapper.get('input[type=checkbox]').setValue(false);
        await flushPromises();
        expect(wrapper.get('#interview-title').element.value).toBe('');
    });

    it('warns on actual route departure, preserving field values when the user stays', async () => {
        const { wrapper, router } = await openPage('interviews', CalendarView);
        await wrapper.get('#interview-message').setValue('Bring your portfolio.');
        const cancelled = router.push({ name: 'home' });
        await decide(false);
        await cancelled;
        expect(wrapper.get('#interview-message').element.value).toBe('Bring your portfolio.');
        const accepted = router.push({ name: 'home' });
        await decide(true);
        await accepted;
        expect(router.currentRoute.value.name).toBe('home');
        expect(protectedDraft()).toBe(false);
        expect(api.post).not.toHaveBeenCalled();
    });
});

describe('scorecard drafts', () => {
    async function openScorecard() {
        const { wrapper: page, router } = await openPage('applications.show', ApplicationView, { id: '3' }, {
            '/v1/employer/applications/3': { data: {
                id: 3, can_score: true, created_at: '2026-04-04T10:00:00Z', status: 'viewed',
                job: { id: 5, title: 'Accountant' }, candidate: { name: 'Sam' }, notes: [], history: [],
                current_stage: { status_key: 'reviewing', name: 'Review' }, interviews: [], stages: [],
            } },
            '/v1/employer/team/eligible': { data: [] },
            '/v1/employer/applications/3/scorecards': { data: [] },
            '/v1/employer/scorecards/templates': { can_manage: true, data: [
                { id: 1, name: 'Interview', criteria: ['Domain experience'] },
                { id: 2, name: 'Assignment', criteria: ['Clarity'] },
            ] },
            '/v1/public/categories': { data: [] },
        });
        const wrapper = page.getComponent(ScorecardPanel);
        await wrapper.get('select[name=template_id]').setValue('1');
        await flushPromises();
        return { wrapper, router };
    }

    it('restores the selected template and score on cancellation, resetting only on confirmation', async () => {
        const { wrapper, router } = await openScorecard();
        const select = () => wrapper.get('select[name=template_id]');
        await wrapper.get('input[type=number]').setValue('5');
        expect(protectedDraft()).toBe(true);
        const cancelled = router.push({ params: { id: '4' }, query: { company_id: '11' } });
        await decide(false);
        await cancelled;
        expect(router.currentRoute.value.params.id).toBe('3');
        select().element.focus();
        await select().setValue('2');
        expect(wrapper.vm.confirming).toBe(true);
        await router.push({ name: 'home' });
        expect(router.currentRoute.value.params.id).toBe('3');
        await decide(false);
        expect(wrapper.vm.confirming).toBe(false);
        await vi.waitFor(() => expect(document.activeElement).toBe(select().element));
        expect(select().element.value).toBe('1');
        expect(wrapper.get('input[type=number]').element.value).toBe('5');
        expect(wrapper.vm.dirty).toBe(true);
        await select().setValue('2');
        await decide(true);
        expect(select().element.value).toBe('2');
        expect(wrapper.text()).toContain('Clarity');
        expect(wrapper.get('input[type=number]').element.value).toBe('3');
        expect(wrapper.vm.dirty).toBe(false);
        expect(protectedDraft()).toBe(false);
        expect(api.put).not.toHaveBeenCalled();
    });

    it('keeps unsaved scores on failed writes and updates the comparison value on retry', async () => {
        const { wrapper } = await openScorecard();
        const save = async () => {
            await wrapper.get('form').trigger('submit');
            await flushPromises();
        };
        api.put.mockRejectedValueOnce(httpError(422, { errors: { 'ratings.0.score': ['Check this score'] } }))
            .mockResolvedValueOnce({ data: { data: {} } });
        await wrapper.get('input[type=number]').setValue('5');
        await save();
        expect(wrapper.text()).toContain('Check this score');
        expect(wrapper.vm.dirty).toBe(true);
        await save();
        expect(api.put).toHaveBeenCalledTimes(2);
        expect(wrapper.vm.dirty).toBe(false);
        await wrapper.get('input[type=number]').setValue('3');
        expect(wrapper.vm.dirty).toBe(true);
        await wrapper.get('input[type=number]').setValue('5');
        expect(wrapper.vm.dirty).toBe(false);
    });

    it('reports unsaved and pending state to the application, preserving ratings across template creation', async () => {
        const { wrapper } = await openScorecard();
        expect(wrapper.vm.dirty).toBe(false);
        await click(wrapper, 'Add template');
        await wrapper.get('input[name=name]').setValue('New criteria');
        await wrapper.get('textarea[name=criteria]').setValue('Skill');
        expect(wrapper.vm.dirty).toBe(true);
        await wrapper.get('input[type=number]').setValue('4');
        api.post.mockResolvedValueOnce({ data: { data: { id: 2 } } });
        await click(wrapper, 'Save template');
        await flushPromises();
        expect(api.post).toHaveBeenCalledOnce();
        expect(wrapper.get('select[name=template_id]').element.value).toBe('1');
        expect(wrapper.get('input[type=number]').element.value).toBe('4');
        const pending = deferred();
        api.put.mockReturnValueOnce(pending.promise);
        await wrapper.findAll('form').find(form => form.find('select[name=template_id]').exists()).trigger('submit');
        await flushPromises();
        expect(wrapper.vm.saving).toBe(true);
        pending.resolve({ data: { data: {} } });
        await flushPromises();
        expect(wrapper.vm.dirty).toBe(false);
        await wrapper.get('select[name=template_id]').setValue('2');
        expect(dialog()).toBeNull();
    });
});
