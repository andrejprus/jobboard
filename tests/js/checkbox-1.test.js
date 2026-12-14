import { describe, expect, it, vi } from 'vitest';
import api from '@/api/client';
import english from '@/localization/locales/en.json';
import lithuanian from '@/localization/locales/lt.json';
import { categories } from '@/modules/notifications/types';
import { useLanguageStore } from '@/stores/language';
import { flushPromises, mountApp, USERS } from './audiences/helpers';
import { deferred } from './helpers';

const response = data => ({ data: { data } });
const parent = 'input[type=checkbox][data-checkbox-parent]';

function switchToLithuanian(onTestFinished) {
    const language = useLanguageStore();
    const change = (locale, entries) => language.prime({
        languages: [{ code: locale }],
        translations: { locale, groups: ['components', 'employer', 'notifications'], entries },
    });
    onTestFinished(() => change('en', english));
    change('lt', lithuanian);
}

it('limits report selection, downloads and previews to the active grouping and restores hidden metrics', async ({ onTestFinished }) => {
    const labels = { applications: 'Applications', hires: 'Hires', rejections: 'Rejections', views: 'Views' };
    const read = vi.spyOn(api, 'get').mockImplementation(async url => {
        if (url === '/v1/employer/analytics') return response({ labels: { ...labels } });
        if (url === '/v1/employer/reports') return response([{ label: 'Job', hires: 2 }]);
        return response([]);
    });
    const { wrapper } = await mountApp({
        path: '/employer/reports?company_id=11', user: USERS.employer, attachTo: document.body,
    });
    const group = wrapper.get('select[name=group]');
    const form = group.element.form;
    const preview = form.querySelector('button[type=submit]');
    const all = wrapper.get(parent);
    const downloads = () => [...form.querySelectorAll('a[download]')].map(link => new URL(link.href).searchParams);
    expect(all.element.indeterminate).toBe(true);
    await all.trigger('click');
    expect(all.element.checked).toBe(true);
    expect(downloads().map(params => params.get('format'))).toEqual(['csv', 'xlsx', 'json', 'pdf']);
    for (const params of downloads()) {
        expect(params.getAll('metrics[]')).toEqual(Object.keys(labels));
        expect(params.get('company_id')).toBe('11');
    }

    await group.setValue('job');
    expect(wrapper.find('input[value=views]').exists()).toBe(false);
    expect(all.element.checked).toBe(true);
    await all.trigger('click');
    expect(downloads()).toHaveLength(0);
    expect(preview.disabled).toBe(true);
    form.requestSubmit();
    await flushPromises();
    expect(read.mock.calls.some(([url]) => url === '/v1/employer/reports')).toBe(false);
    await wrapper.get('input[value=hires]').trigger('click');
    expect(all.element.indeterminate).toBe(true);
    expect(downloads()[0].getAll('metrics[]')).toEqual(['hires']);
    preview.click();
    await flushPromises();
    const [, { params }] = read.mock.calls.find(([url]) => url === '/v1/employer/reports');
    expect(params.getAll('metrics[]')).toEqual(['hires']);
    expect(params.get('group')).toBe('job');
    expect(params.get('company_id')).toBe('11');
    expect(wrapper.get('table').text()).toContain('Hires');

    await group.setValue('summary');
    expect(wrapper.get('input[value=views]').element.checked).toBe(true);
    expect(downloads()[0].getAll('metrics[]')).toEqual(['views', 'hires']);
    labels.hires = 'Įdarbinta';
    switchToLithuanian(onTestFinished);
    await flushPromises();
    expect(wrapper.get('table').text()).toContain(labels.hires);
    expect(all.element.closest('label').textContent).toContain(lithuanian['components.selection.all']);
    expect(all.element.closest('fieldset').querySelector('legend').textContent).toContain(lithuanian['employer.ui.metrics']);
    expect(wrapper.get('input[value=hires]').element.closest('label').textContent).toContain(labels.hires);
    expect(wrapper.get(parent).element.indeterminate).toBe(true);
    expect(downloads()[0].getAll('metrics[]')).toEqual(['views', 'hires']);
});

it('keeps summary previews within the selected company', async () => {
    const late = deferred();
    const read = vi.spyOn(api, 'get').mockImplementation(async url => {
        if (url === '/v1/employer/analytics') return response({ labels: { applications: 'Applications' } });
        if (url === '/v1/employer/jobs') return response([{ id: 33, title: 'Developer' }]);
        if (url === '/v1/employer/reports') return response({ applications: 18 });
        return response([]);
    });
    const { wrapper, router } = await mountApp({
        path: '/employer/reports?company_id=11', user: USERS.employer, attachTo: document.body,
    });
    expect(wrapper.get(parent).element.checked).toBe(true);
    const job = wrapper.get('select[name=job_id]');
    await job.setValue('33');
    job.element.form.requestSubmit();
    await flushPromises();
    expect(wrapper.findAll('table td').map(cell => cell.text())).toEqual(['Applications', '18']);
    read.mockReturnValueOnce(late.promise);
    job.element.form.requestSubmit();
    await flushPromises();
    const reports = read.mock.calls.filter(([url]) => url === '/v1/employer/reports');
    expect(reports).toHaveLength(2);
    expect(reports[1][1].params.get('job_id')).toBe('33');
    await router.push({ name: 'employer.reports', query: { company_id: '13' } });
    await flushPromises();
    expect(wrapper.find('table').exists()).toBe(false);
    late.resolve(response({ applications: 19 }));
    await flushPromises();
    expect(wrapper.find('table').exists()).toBe(false);
    const download = new URL(wrapper.get('a[download]').element.href);
    expect(download.searchParams.get('company_id')).toBe('13');
    expect(download.searchParams.has('job_id')).toBe(false);
    expect(download.searchParams.getAll('metrics[]')).toEqual(['applications']);
});

describe.each(['candidate', 'employer'])('%s notification settings', audience => {
    it('saves in-app categories as booleans independently of email and reflects the saved selection', async ({ onTestFinished }) => {
        const endpoint = `/v1/${audience}/notifications/preferences`;
        const enabled = value => Object.fromEntries(categories.map(category => [category, value]));
        const preferences = {
            in_app: { ...enabled(false), applications: true },
            search_digest: 'weekly',
            email: audience === 'employer' ? { applications: true } : {},
        };
        vi.spyOn(api, 'get').mockImplementation(async url => url === endpoint ? response(preferences) : response([]));
        const saving = deferred();
        const patch = vi.spyOn(api, 'patch').mockReturnValueOnce(saving.promise);
        const { wrapper } = await mountApp({ path: `/${audience}/settings`, user: USERS[audience], attachTo: document.body });
        const form = wrapper.get('#notification-settings form');
        const all = form.get(parent);
        const field = category => form.get(`input[value="${category}"]`);
        expect(all.element.indeterminate).toBe(true);
        expect(all.element.closest('label').textContent).toContain(english['notifications.category.all']);
        await all.trigger('click');
        expect(categories.every(category => field(category).element.checked)).toBe(true);
        await all.trigger('click');
        expect(categories.every(category => !field(category).element.checked)).toBe(true);
        expect(all.element.indeterminate).toBe(false);
        await field('messages').trigger('click');
        switchToLithuanian(onTestFinished);
        await flushPromises();
        expect(all.element.closest('label').textContent).toContain(lithuanian['notifications.category.all']);
        expect(all.element.indeterminate).toBe(true);
        await form.trigger('submit');
        await flushPromises();
        expect(patch).toHaveBeenCalledExactlyOnceWith(endpoint, {
            in_app: { ...enabled(false), messages: true },
            search_digest: 'weekly',
            ...(audience === 'employer' ? { email: { applications: true } } : {}),
        }, undefined);
        expect(all.element.matches(':disabled')).toBe(true);
        expect(field('messages').element.matches(':disabled')).toBe(true);
        saving.resolve(response({ ...preferences, in_app: enabled(true) }));
        await flushPromises();
        expect(all.element.checked).toBe(true);
        expect(all.element.indeterminate).toBe(false);
        expect(all.element.matches(':disabled')).toBe(false);
        expect(form.find('[role=status]').exists()).toBe(true);
        await all.trigger('click');
        expect(form.find('[role=status]').exists()).toBe(false);
    });
});
