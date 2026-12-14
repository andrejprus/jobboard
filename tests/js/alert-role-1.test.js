import { afterEach, describe, expect, it, vi } from 'vitest';
import { DOMWrapper } from '@vue/test-utils';
import api from '@/api/client';
import CandidateOfferPanel from '@/components/applications/CandidateOfferPanel.vue';
import CompanySavedSearches from '@/modules/companies/components/public/CompanySavedSearches.vue';
import { visibilityChanges } from '@/modules/candidate-profile/schemas/visibilityChanges';
import { flushPromises, mountApp, USERS } from './audiences/helpers';
import { deferred, httpError, mountPage } from './helpers';

vi.mock('@/api/client', async (original) => ({
    ...(await original()),
    default: { get: vi.fn(), post: vi.fn(), patch: vi.fn(), delete: vi.fn() },
}));

const root = new DOMWrapper(document.body);
const alert = () => root.get('[role="alertdialog"]');
const decide = async (confirm) => {
    await alert().get(confirm ? 'footer button:last-child' : 'footer button:first-child').trigger('click');
    await flushPromises();
};
const byText = (view, label) => view.findAll('button').find((button) => button.text() === label);
const response = (data, meta = {}) => ({ data: { data, meta } });
const privacy = { profile_audience: 'public', hidden_company_ids: [], visible_contacts: [], field_visibility: { phone: 'private' } };
let wrapper;

async function visit(path, data) {
    api.get.mockImplementation(async (url) => response(url === '/v1' + path ? data : []));
    const app = await mountApp({ path, user: USERS.candidate, attachTo: document.body });
    wrapper = app.wrapper;
    return app;
}

afterEach(() => {
    wrapper?.unmount();
    wrapper = undefined;
    vi.resetAllMocks();
});

describe('Candidate decisions', () => {
    it('counts only other sessions and keeps their opaque handles outside the dialog', async () => {
        const current = { id: 'my-session', user_agent: 'Desktop', current: true, last_activity_at: '2026-01-01T10:00:00Z' };
        const sessions = [current, { ...current, id: 'other-a', current: false }, { ...current, id: 'other-b', current: false }];
        api.get.mockImplementation(async (path) => path === '/v1/auth/sessions'
            ? response({ available: true, sessions: [...sessions] }) : response([]));
        api.delete.mockImplementation(async () => { sessions.splice(1); });
        ({ wrapper } = await mountApp({ path: '/account/sessions', user: USERS.candidate }));
        await byText(wrapper, 'End other sessions').trigger('click');
        expect(alert().text()).toContain('Other sessions to end: 2');
        expect(alert().text()).not.toContain('other-a');
        await decide(false);
        expect(api.delete).not.toHaveBeenCalled();
        await byText(wrapper, 'End other sessions').trigger('click');
        await decide(true);
        expect(api.delete).toHaveBeenCalledExactlyOnceWith('/v1/auth/sessions');
        expect(byText(wrapper, 'End other sessions')).toBeUndefined();
        expect(wrapper.text()).toContain('Desktop');
    });

    it('can cancel a section switch, then discard edits when leaving the profile', async () => {
        const { router } = await visit('/candidate/profile', {
            id: 7, name: 'Ada', profile: { first_name: 'Ada' }, skills: [], completion: { percent: 40, missing: [] },
        });
        const first = wrapper.get('input[name=first_name]');
        await first.setValue('Changed');
        const switchSection = router.push({ name: 'candidate.profile', query: { section: 'work' } });
        await flushPromises();
        await decide(false);
        await switchSection;
        expect(first.element.value).toBe('Changed');
        expect(router.currentRoute.value.query.section).toBeUndefined();
        const leave = router.push({ name: 'candidate.applications' });
        await vi.waitFor(() => expect(root.find('[role=alertdialog]').exists()).toBe(true));
        await decide(true);
        await leave;
        expect(router.currentRoute.value.name).toBe('candidate.applications');
        expect(api.patch).not.toHaveBeenCalled();
    });

    it('confirms only newly visible fields before saving and never sends an account request on cancel', async () => {
        await visit('/candidate/privacy', privacy);
        api.patch.mockResolvedValue(response({ ...privacy, field_visibility: { phone: 'public' } }));
        await wrapper.get('#privacy-phone').setValue('public');
        await wrapper.get('form').trigger('submit');
        await flushPromises();
        expect(api.patch).not.toHaveBeenCalled();
        expect(alert().text()).toContain('Public');
        expect(alert().text()).toContain('International phone');
        expect(alert().text()).not.toContain('Education');
        await decide(false);
        expect(api.patch).not.toHaveBeenCalled();
        await wrapper.get('form').trigger('submit');
        await flushPromises();
        await decide(true);
        expect(api.patch).toHaveBeenCalledExactlyOnceWith('/v1/candidate/privacy',
            expect.objectContaining({ field_visibility: expect.objectContaining({ phone: 'public' }) }), undefined);
        await byText(wrapper, 'Request account deletion').trigger('click');
        await decide(false);
        expect(api.post).not.toHaveBeenCalled();
    });

    it('compares overlapping employer groups and respects a private profile ceiling', () => {
        const before = { ...privacy, profile_audience: 'applications_only', field_visibility: { phone: 'public' } };
        const different = { ...before, profile_audience: 'verified_employers' };
        const compare = (updated) => visibilityChanges(before, updated, { phone: 'phone' }, [], key => key);
        expect(compare({ ...before, profile_audience: 'private' })).toEqual([]);
        expect(compare({ ...before, field_visibility: { phone: 'verified_employers' } })).toEqual([]);
        expect(compare(different).join(' ')).toContain('phone');
    });

    it('keeps the original form open when discarding or revoking shared résumé access is cancelled', async () => {
        await visit('/candidate/resumes', [{
            id: 3, title: 'Engineer', language: 'en', visibility: 'discoverable', versions: [],
            grants: [{ id: 1, version_id: 7, company: { name: 'Test company' } }],
        }]);
        await byText(wrapper, 'Edit details').trigger('click');
        await flushPromises();
        const editor = root.get('[role=dialog]');
        await editor.get('#candidate-resume-visibility').setValue('private');
        await editor.get('form').trigger('submit');
        await flushPromises();
        expect(alert().text()).toContain('Test company');
        await decide(false);
        await editor.get('footer button:first-child').trigger('click');
        await flushPromises();
        await decide(false);
        expect(editor.get('#candidate-resume-visibility').element.value).toBe('private');
        expect(api.patch).not.toHaveBeenCalled();
        await editor.get('form').trigger('submit');
        await flushPromises();
        api.patch.mockResolvedValueOnce(response({}));
        await decide(true);
        expect(api.patch).toHaveBeenCalledExactlyOnceWith('/v1/candidate/resumes/3', {
            title: 'Engineer', language: 'en', visibility: 'private',
        }, undefined);
    });

    it('paginates company searches and ignores a late page response after changing accounts', async () => {
        const previous = deferred();
        api.get.mockResolvedValueOnce(response([{ id: 8, title: 'First page', filters: {} }], { current_page: 1, last_page: 2 }))
            .mockImplementationOnce(() => previous.promise)
            .mockResolvedValueOnce(response([{ id: 19, title: 'New owner', filters: {} }], { current_page: 1, last_page: 1 }));
        const mounted = await mountPage(CompanySavedSearches, {
            path: '/companies', user: USERS.candidate, props: { filters: {} }, attachTo: document.body,
        });
        wrapper = mounted.wrapper;
        await wrapper.get('button').trigger('click');
        await flushPromises();
        await root.get('[role=dialog]').findAll('nav button').at(-1).trigger('click');
        expect(api.get.mock.calls.at(-1)[1].params.page).toBe(2);
        mounted.auth.setUser({ ...USERS.candidate, id: 401 });
        await flushPromises();
        await wrapper.get('button').trigger('click');
        await flushPromises();
        previous.resolve(response([{ id: 9, title: 'Former owner', filters: {} }], { current_page: 2, last_page: 2 }));
        await flushPromises();
        const dialog = root.get('[role=dialog]');
        expect(dialog.text()).toContain('New owner');
        expect(dialog.text()).not.toContain('Former owner');
        await dialog.get('[data-test=editable-edit]').trigger('click');
        expect(dialog.get('[data-test=editable-input]').element.value).toBe('New owner');
    });

    it('retains the selected saved company search on error, blocks duplicate requests and retries', async () => {
        const list = [{ id: 14, title: 'Research teams', filters: {} }];
        api.get.mockResolvedValue(response(list));
        const pending = deferred();
        api.delete.mockImplementationOnce(() => pending.promise).mockResolvedValueOnce(response({}));
        ({ wrapper } = await mountPage(CompanySavedSearches, {
            path: '/companies', user: USERS.candidate, props: { filters: {} }, attachTo: document.body,
        }));
        await wrapper.get('button').trigger('click');
        await flushPromises();
        const row = () => root.get('[role=dialog] li');
        await row().get('button[aria-haspopup="dialog"]').trigger('click');
        expect(alert().text()).toContain('Research teams');
        expect(api.delete).not.toHaveBeenCalled();
        await decide(false);
        expect(api.delete).not.toHaveBeenCalled();
        await row().get('button[aria-haspopup="dialog"]').trigger('click');
        await decide(true);
        expect(alert().attributes('aria-busy')).toBe('true');
        expect(alert().get('footer button:last-child').element.disabled).toBe(true);
        expect(api.delete).toHaveBeenCalledExactlyOnceWith('/v1/candidate/company-searches/14', undefined);
        pending.reject(httpError(503, { message: 'Please retry.' }));
        await flushPromises();
        expect(alert().get('[role=alert]').text()).toContain('Please retry.');
        expect(row().text()).toContain('Research teams');
        await decide(true);
        expect(api.delete).toHaveBeenCalledTimes(2);
        expect(root.find('[role=alertdialog]').exists()).toBe(false);
        expect(root.get('[role=dialog]').text()).not.toContain('Research teams');
    });

    it('identifies the company and date for a declined interview and sends the selected action once', async () => {
        const interview = {
            id: 35, status: 'invited', title: 'Design meeting', format: 'remote', company: { name: 'Test company' },
            starts_at: '2040-01-01T10:00:00Z', ends_at: '2040-01-01T11:00:00Z',
        };
        api.patch.mockResolvedValue(response({ ...interview, status: 'declined' }));
        await visit('/candidate/interviews', [interview]);
        await byText(wrapper, 'Decline').trigger('click');
        expect(alert().text()).toContain('Test company');
        expect(alert().text()).toContain('2040');
        await decide(false);
        expect(api.patch).not.toHaveBeenCalled();
        await byText(wrapper, 'Decline').trigger('click');
        await decide(true);
        expect(api.patch).toHaveBeenCalledExactlyOnceWith('/v1/candidate/interviews/35', { status: 'declined' }, undefined);
        expect(byText(wrapper, 'Decline')).toBeUndefined();
    });

    it('explains which offer is being accepted and refreshes the status on a conflict', async () => {
        const offer = { id: 5, title: 'Design role', terms: 'Full time', version: 1, status: 'sent', expires_on: '2040-01-01' };
        api.get.mockResolvedValueOnce(response([offer], { can_respond: true }))
            .mockResolvedValueOnce(response([{ ...offer, status: 'expired' }], { can_respond: false }));
        api.post.mockRejectedValueOnce(httpError(503, { message: 'Retry later.' }))
            .mockRejectedValueOnce(httpError(409, { message: 'Expired.' }));
        ({ wrapper } = await mountPage(CandidateOfferPanel, {
            user: USERS.candidate, props: { applicationId: 7, company: 'Test company', job: 'Designer' }, attachTo: document.body,
        }));
        await byText(wrapper, 'Accept offer').trigger('click');
        expect(alert().text()).toContain('Test company');
        expect(alert().text()).toContain('Designer');
        expect(alert().get('footer button:last-child').text()).toBe('Accept offer');
        expect(api.post).not.toHaveBeenCalled();
        await decide(true);
        expect(alert().get('[role=alert]').text()).toContain('Retry later.');
        await decide(true);
        expect(root.find('[role=alertdialog]').exists()).toBe(false);
        expect(wrapper.text()).toContain('Expired');
        expect(byText(wrapper, 'Accept offer')).toBeUndefined();
        expect(wrapper.emitted('responded')).toBeUndefined();
    });
});
