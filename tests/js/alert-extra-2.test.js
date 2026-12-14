import { describe, expect, it, vi } from 'vitest';
import { DOMWrapper } from '@vue/test-utils';
import api from '@/api/client';
import { categories } from '@/modules/notifications/types';
import { useLanguageStore } from '@/stores/language';
import { flushPromises, mountApp, USERS } from './audiences/helpers';
import { deferred, httpError } from './helpers';

vi.mock('@/api/client', async original => ({
    ...await original(),
    default: { get: vi.fn(), patch: vi.fn(), post: vi.fn() },
}));

const response = data => ({ data: { data } });
const destination = { name: 'changelog' };
const body = new DOMWrapper(document.body);
const dialog = () => body.get('dialog[open][role=alertdialog]');
const protectedFromReload = () => !window.dispatchEvent(new Event('beforeunload', { cancelable: true }));
const settingField = audience => audience === 'candidate' ? '[name=locale]' : '[name=default_job_visibility]';

async function openSettings(audience) {
    const preferences = {
        in_app: Object.fromEntries(categories.map(category => [category, true])),
        search_digest: 'off',
        email: audience === 'employer' ? { applications: true } : {},
    };
    const endpoint = '/v1/' + audience + '/notifications/preferences';
    api.get.mockImplementation(async url => {
        if (url === endpoint) return response(structuredClone(preferences));
        if (url === '/v1/candidate/profile') return response({ profile: { preferred_locale: 'en' } });
        if (url === '/v1/employer/settings') return response({ default_job_visibility: 'closed' });
        return response([]);
    });
    const { wrapper, router, plugins, auth } = await mountApp({
        path: '/' + audience + '/settings', user: USERS[audience], attachTo: document.body,
    });
    const notifications = wrapper.get('#notification-settings form');
    const field = wrapper.get(settingField(audience));
    const settings = new DOMWrapper(field.element.form);
    const cache = plugins[2][1].queryClient;
    expect(protectedFromReload()).toBe(false);
    return { notifications, field, settings, router, preferences, cache, endpoint, auth, wrapper };
}

async function leave(router, discard) {
    const pending = router.push(destination);
    await flushPromises();
    expect(body.findAll('[role=alertdialog]')).toHaveLength(1);
    expect(dialog().text()).toContain('Discard changes?');
    expect(document.activeElement).toBe(dialog().get('[data-autofocus]').element);
    await dialog().get(discard ? 'footer button:last-child' : '[data-autofocus]').trigger('click');
    await flushPromises();
    expect(body.find('[role=alertdialog]').exists()).toBe(false);
    await pending;
}

describe.each([
    ['candidate', 'en', 'lt'],
    ['employer', 'closed', 'active'],
])('%s settings', (audience, initial, changed) => {
    it('keeps both drafts on cancel and discards both with just one decision', async () => {
        const { router, field, notifications } = await openSettings(audience);
        await field.setValue(changed);
        expect(protectedFromReload()).toBe(true);
        await field.setValue(initial);
        expect(protectedFromReload()).toBe(false);
        const category = notifications.get('input[type=checkbox]');
        await category.setValue(false);
        expect(protectedFromReload()).toBe(true);
        await field.setValue(changed);
        await leave(router, false);
        expect(router.currentRoute.value.name).toBe(audience + '.settings');
        expect(category.element.checked).toBe(false);
        expect(field.element.value).toBe(changed);
        await leave(router, true);
        expect(router.currentRoute.value.name).toBe(destination.name);
        expect(protectedFromReload()).toBe(false);
        expect(api.patch).not.toHaveBeenCalled();
    });

    it('blocks leaving during a write, keeps failed edits and tracks each successful save separately', async () => {
        const { router, field, settings, notifications, endpoint, preferences } = await openSettings(audience);
        await field.setValue(changed);
        await notifications.get('select').setValue('daily');
        const request = deferred();
        api.patch.mockReturnValueOnce(request.promise);
        await notifications.trigger('submit');
        await flushPromises();
        expect(api.patch).toHaveBeenCalledWith(endpoint, expect.objectContaining({ search_digest: 'daily' }), undefined);
        await router.push(destination);
        expect(router.currentRoute.value.name).toBe(audience + '.settings');
        expect(body.find('[role=alertdialog]').exists()).toBe(false);
        request.reject(httpError(422, { message: 'Please retry' }));
        await flushPromises();
        expect(notifications.get('[role=alert]').text()).toContain('Please retry');
        api.patch.mockResolvedValueOnce(response(audience === 'candidate'
            ? { profile: { preferred_locale: changed } } : { default_job_visibility: changed }));
        await settings.trigger('submit');
        await flushPromises();
        expect(api.patch).toHaveBeenCalledTimes(2);
        await leave(router, false);
        expect(notifications.get('select').element.value).toBe('daily');
        api.patch.mockResolvedValueOnce(response({ ...preferences, search_digest: 'daily' }));
        await notifications.trigger('submit');
        await flushPromises();
        expect(api.patch).toHaveBeenCalledTimes(3);
        expect(protectedFromReload()).toBe(false);
        await router.push(destination);
        expect(router.currentRoute.value.name).toBe(destination.name);
    });

    it('keeps unsaved settings on failed submission and allows leaving after reverting', async () => {
        const { router, field, settings } = await openSettings(audience);
        const request = deferred();
        api.patch.mockReturnValueOnce(request.promise);
        await field.setValue(changed);
        await settings.trigger('submit');
        await flushPromises();
        expect(api.patch).toHaveBeenCalledTimes(1);
        await router.push(destination);
        expect(router.currentRoute.value.name).toBe(audience + '.settings');
        request.reject(httpError(422, { message: 'Please retry' }));
        await flushPromises();
        await leave(router, false);
        expect(field.element.value).toBe(changed);
        await field.setValue(initial);
        expect(protectedFromReload()).toBe(false);
        await router.push(destination);
        expect(router.currentRoute.value.name).toBe(destination.name);
    });

    it('merges background changes without losing edits or treating refreshed fields as drafts', async () => {
        const { router, notifications, preferences, cache } = await openSettings(audience);
        await notifications.get('select').setValue('weekly');
        preferences.in_app.applications = false;
        await cache.invalidateQueries({ queryKey: ['notification-preferences'] });
        await flushPromises();
        expect(notifications.get('select').element.value).toBe('weekly');
        expect(notifications.get('input[type=checkbox]').element.checked).toBe(false);
        await leave(router, false);
        await notifications.get('select').setValue('off');
        expect(protectedFromReload()).toBe(false);
        await router.push(destination);
        expect(router.currentRoute.value.name).toBe(destination.name);
        expect(api.patch).not.toHaveBeenCalled();
    });

    it('does not reapply a late read that started before the notification save', async () => {
        const { notifications, cache, preferences } = await openSettings(audience);
        await notifications.get('select').setValue('daily');
        const lateRead = deferred();
        api.get.mockReturnValueOnce(lateRead.promise);
        const refresh = cache.invalidateQueries({ queryKey: ['notification-preferences'] });
        await flushPromises();
        api.patch.mockResolvedValueOnce(response({ ...preferences, search_digest: 'daily' }));
        await notifications.trigger('submit');
        await flushPromises();
        expect(api.patch).toHaveBeenCalledTimes(1);
        lateRead.resolve(response({ ...preferences, search_digest: 'weekly' }));
        await refresh;
        await flushPromises();
        expect(notifications.get('select').element.value).toBe('daily');
        expect(protectedFromReload()).toBe(false);
    });

    it('resets both drafts when the signed-in account changes', async () => {
        const { auth, field, notifications, wrapper } = await openSettings(audience);
        await field.setValue(changed);
        await notifications.get('select').setValue('daily');
        auth.setUser({ ...USERS[audience], id: 33 });
        await flushPromises();
        expect(wrapper.get('#notification-settings select').element.value).toBe('off');
        expect(wrapper.get(settingField(audience)).element.value).toBe(initial);
        expect(protectedFromReload()).toBe(false);
    });
});

it('keeps the language selection when the candidate presses Escape', async () => {
    const { router, wrapper } = await openSettings('candidate');
    useLanguageStore().languages = [{ code: 'en', name: 'English' }, { code: 'lt', name: 'Lietuvių' }];
    await flushPromises();
    const language = wrapper.get('select[name=locale]');
    await language.setValue('lt');
    const pending = router.push(destination);
    await flushPromises();
    await dialog().trigger('keydown', { key: 'Escape' });
    await pending;
    expect(router.currentRoute.value.name).toBe('candidate.settings');
    expect(language.element.value).toBe('lt');
    expect(api.patch).not.toHaveBeenCalled();
});

it('retains the account settings draft across a company query refresh', async () => {
    const { router, field, wrapper } = await openSettings('employer');
    await field.setValue('active');
    await router.push({ name: 'employer.settings', query: { company_id: '11' } });
    await flushPromises();
    expect(wrapper.get('[name=default_job_visibility]').element.value).toBe('active');
    await leave(router, false);
    expect(api.patch).not.toHaveBeenCalled();
});

it('guards employer email changes independently of default vacancy visibility', async () => {
    const { router, notifications, field, preferences, endpoint } = await openSettings('employer');
    const email = notifications.findAll('input[type=checkbox]').at(-1);
    await email.setValue(false);
    await leave(router, false);
    await field.setValue('active');
    const updated = { ...preferences, email: { applications: false } };
    api.patch.mockResolvedValueOnce(response(updated));
    await notifications.trigger('submit');
    await flushPromises();
    expect(api.patch).toHaveBeenCalledExactlyOnceWith(endpoint, updated, undefined);
    await leave(router, false);
    expect(email.element.checked).toBe(false);
    await field.setValue('closed');
    expect(protectedFromReload()).toBe(false);
});
