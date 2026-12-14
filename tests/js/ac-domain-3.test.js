import { describe, expect, it, vi } from 'vitest';
import api from '@/api/client';
import { useLanguageStore } from '@/stores/language';
import english from '@/localization/locales/en.json';
import lithuanian from '@/localization/locales/lt.json';
import JobsView from '@/modules/jobs/pages/JobsView.vue';
import EmployerApplicationsView from '@/modules/applications/pages/EmployerApplicationsView.vue';
import CandidateSearch from '@/modules/recruitment/pages/CandidateSearch.vue';
import { employer, flushPromises, makeJob, mountPage, respondByUrl } from './helpers';

vi.mock('@/api/client', async original => ({
    ...(await original()),
    default: { get: vi.fn() },
}));

const jobsUrl = '/v1/employer/jobs';
const applicationsUrl = '/v1/employer/applications';
const candidatesUrl = '/v1/employer/candidate-search';
const options = () => [...document.querySelectorAll('[role="option"]:not([aria-disabled="true"])')];
const labels = () => options().map(option => option.textContent.trim());

async function enter(input, value) {
    input.element.focus();
    await input.setValue(value);
    await flushPromises();
}

describe('Employer search suggestions', () => {
    it('matches vacancy titles and locations within the selected lifecycle and submits only the chosen text', async () => {
        const job = makeJob({ title: 'Systems engineer', location: 'Vilnius', lifecycle: 'active', priority: 'normal', actions: [] });
        const other = { ...job, id: 21, title: 'Systems technician', lifecycle: 'draft', location: 'Kaunas' };
        respondByUrl(api.get, { [jobsUrl]: { data: [job, other] } });
        const { wrapper, router } = await mountPage(JobsView, { attachTo: document.body, path: '/employer/jobs?company_id=11', user: employer });
        const query = wrapper.get('#job-management-search');
        expect(query.attributes('role')).toBe('combobox');
        await wrapper.get('#job-management-status').setValue('active');
        await enter(query, 'sys');
        expect(labels()).toEqual([job.title]);
        await enter(query, 'Vil');
        expect(labels()).toEqual([job.location]);
        await query.trigger('keydown', { key: 'ArrowDown' });
        await query.trigger('keydown', { key: 'Enter' });
        await flushPromises();
        expect(query.element.value).toBe(job.location);
        expect(router.currentRoute.value.query.search).toBeUndefined();
        await wrapper.get('form').trigger('submit');
        await flushPromises();
        expect(router.currentRoute.value.query).toMatchObject({ company_id: '11', search: job.location, lifecycle: 'active' });
        await enter(query, 'sys');
        await router.push({ query: { company_id: '12' } });
        await flushPromises();
        expect(labels()).toEqual([]);
        expect(wrapper.get('#job-management-search').element.value).toBe('');
    });

    it('restricts applicant suggestions to the chosen job and clears a private search before changing company', async () => {
        const first = { id: 3, title: 'Specialist' };
        const second = { id: 4, title: 'Engineer' };
        const rows = [
            { id: 1, job: first, candidate: { name: 'Sam Seeker', email: 'private@example.test' } },
            { id: 2, job: second, candidate: { name: 'Sam Applicant' } },
        ];
        respondByUrl(api.get, {
            [jobsUrl]: { data: [first, second] },
            [applicationsUrl]: ({ params }) => ({ data: params.company_id === '11' ? rows : [] }),
        });
        const { wrapper, router, auth } = await mountPage(EmployerApplicationsView, {
            attachTo: document.body, path: '/employer/candidates?company_id=11', user: employer,
        });
        const query = wrapper.get('input[name="search"]');
        await wrapper.get('form select').setValue('3');
        const requests = api.get.mock.calls.length;
        await enter(query, 'Sam');
        expect(labels()).toEqual(['Sam Seeker']);
        expect(api.get.mock.calls).toHaveLength(requests);
        options()[0].click();
        await flushPromises();
        expect(query.element.value).toBe('Sam Seeker');
        await wrapper.get('form').trigger('submit');
        await flushPromises();
        expect(api.get).toHaveBeenLastCalledWith(applicationsUrl, expect.objectContaining({
            params: expect.objectContaining({ company_id: '11', job_id: 3, search: 'Sam Seeker' }),
        }));
        await enter(query, 'Sam');
        expect(labels()).toEqual(['Sam Seeker']);
        auth.setUser({ ...employer, id: 8 });
        await flushPromises();
        expect(query.element.value).toBe('');
        expect(labels()).toEqual([]);
        await enter(query, 'Sam');
        await wrapper.get('form').trigger('submit');
        await flushPromises();
        await router.push({ query: { company_id: '12' } });
        await flushPromises();
        expect(query.element.value).toBe('');
        const next = api.get.mock.calls.filter(([url, { params }]) => url === applicationsUrl && params.company_id === '12');
        expect(next.length).toBeGreaterThan(0);
        for (const [, { params }] of next) expect(params.search).toBeUndefined();
        await enter(query, 'Sam');
        expect(labels()).toEqual([]);
    });

    it('relabels professional groups and refreshes the authorized directory without submitting the draft', async ({ onTestFinished }) => {
        const card = { id: 5, name: 'Sam', skills: [{ id: 9, name: 'CSS' }] };
        const localized = { ...card, profile: { profession_label: 'CSS kūrėjas', specialization_label: 'CSS animacijos' } };
        api.get.mockResolvedValueOnce({ data: { data: [card] } }).mockResolvedValue({ data: { data: [localized] } });
        const { wrapper, pinia } = await mountPage(CandidateSearch, {
            attachTo: document.body, path: '/employer/candidate-search?company_id=11', user: employer,
        });
        const field = wrapper.get('#keywords');
        await enter(field, 'css');
        expect(labels()).toEqual(['CSS']);
        const changeLocale = (locale, entries) => useLanguageStore(pinia).prime({
            languages: [{ code: locale }],
            translations: { locale, groups: ['candidate', 'common'], entries },
        });
        onTestFinished(() => changeLocale('en', english));
        changeLocale('lt', lithuanian);
        await flushPromises();
        expect(field.element.value).toBe('css');
        expect(api.get).toHaveBeenLastCalledWith(candidatesUrl, expect.objectContaining({ params: { company_id: '11' } }));
        expect(labels().sort()).toEqual(['CSS', 'CSS animacijos', 'CSS kūrėjas']);
        const list = document.getElementById(field.attributes('aria-controls'));
        expect(list.textContent).toContain(lithuanian['common.ui.skills']);
    });

    it('offers only professional search terms and preserves arbitrary expressions in Boolean mode', async () => {
        const card = {
            id: 5, name: 'Sam Seeker', email: 'secret@example.test', skills: [{ id: 6, name: 'Vue' }],
            profile: { headline: 'Vue developer', profession_label: 'Vue engineer', contact_email: 'vue@example.test' },
        };
        respondByUrl(api.get, { [candidatesUrl]: { data: [card] } });
        const { wrapper } = await mountPage(CandidateSearch, {
            attachTo: document.body, path: '/employer/candidate-search?company_id=11', user: employer,
        });
        const query = wrapper.get('#keywords');
        const requests = api.get.mock.calls.length;
        await enter(query, 'vu');
        expect(labels().sort()).toEqual(['Vue', 'Vue developer', 'Vue engineer']);
        expect(api.get.mock.calls).toHaveLength(requests);
        await wrapper.get('#candidate-search-mode').setValue('boolean');
        await flushPromises();
        const expression = wrapper.get('#keywords');
        expect(expression.element.value).toBe('vu');
        const text = 'Vue AND (Laravel OR PHP)';
        await enter(expression, text);
        expect(expression.attributes('role')).not.toBe('combobox');
        expect(labels()).toEqual([]);
        await wrapper.get('form').trigger('submit');
        await flushPromises();
        expect(api.get).toHaveBeenLastCalledWith(candidatesUrl, expect.objectContaining({
            params: { company_id: '11', search: text, search_mode: 'boolean' },
        }));
    });
});
