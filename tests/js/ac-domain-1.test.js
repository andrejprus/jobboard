import { createPinia, setActivePinia } from 'pinia';
import { flushPromises, mount } from '@vue/test-utils';
import { describe, expect, it, vi } from 'vitest';
import api from '@/api/client';
import { useLanguageStore } from '@/stores/language';
import { useKeywordSuggestions } from '@/modules/jobs/composables/useKeywordSuggestions';
import JobSearchBar from '@/modules/jobs/components/JobSearchBar.vue';
import HomeJobSearch from '@/modules/public/components/HomeJobSearch.vue';
import CompanyDirectoryFilters from '@/modules/companies/components/CompanyDirectoryFilters.vue';
import { deferred, makeRouter, respondByUrl } from './helpers';

vi.mock('@/api/client', async (original) => ({ ...await original(), default: { get: vi.fn() } }));

const professions = '/v1/public/references/professions';
const skills = '/v1/public/references/skills';
const companies = '/v1/public/companies';

describe('public free-text suggestions', () => {
    it('can select a skill by keyboard on the home page and submit just its name to job search', async () => {
        respondByUrl(api.get, {
            [professions]: { data: [] },
            [skills]: { data: [{ id: 2, name: 'JavaScript' }] },
        });
        const router = makeRouter();
        await router.push('/');
        const wrapper = mount(HomeJobSearch, {
            attachTo: document.body, global: { plugins: [createPinia(), router] },
        });
        const field = wrapper.get('input[name="q"]');
        field.element.focus();
        await field.setValue('Jav');
        await vi.waitFor(() => expect(document.querySelector('[role="option"]')?.textContent).toContain('JavaScript'));
        await field.trigger('keydown', { key: 'ArrowDown' });
        await field.trigger('keydown', { key: 'Enter' });
        expect(field.element.value).toBe('JavaScript');
        expect(router.currentRoute.value.name).toBe('home');
        await wrapper.get('form').trigger('submit');
        await vi.waitFor(() => expect(router.currentRoute.value.name).toBe('jobs'));
        expect(router.currentRoute.value.query.q).toBe('JavaScript');
        expect(router.currentRoute.value.query.skills).toBeUndefined();
    });

    it('sends only category filters to the profession lookup and selects the name without changing the location', async () => {
        respondByUrl(api.get, {
            [professions]: { data: [{ id: 8, name: 'Platform engineer', code: '123456' }] },
            [skills]: { data: [{ id: 2, name: 'Platform operations' }] },
        });
        const filters = { category_id: '4', subcategory_ids: ['7', '9'], country_code: 'LT' };
        const wrapper = mount(JobSearchBar, {
            props: { filters, labels: {}, keyword: '', debounce: 0 }, attachTo: document.body,
            global: { plugins: [createPinia()], stubs: { LocationSearchField: true } },
        });
        const input = wrapper.get('input#search[role="combobox"]');
        input.element.focus();
        await input.setValue('Plat');
        await vi.waitFor(() => expect(document.querySelectorAll('[role="option"]')).toHaveLength(2));
        expect(api.get).toHaveBeenCalledWith(professions, {
            params: { q: 'Plat', group_names: 1, locale: 'en', category_ids: ['4'], subcategory_ids: ['7', '9'] },
            signal: expect.any(AbortSignal),
        });
        expect(api.get).toHaveBeenCalledWith(skills, {
            params: { q: 'Plat', locale: 'en', per_page: 20 }, signal: expect.any(AbortSignal),
        });
        const list = document.querySelector('[role="listbox"]');
        expect(list.textContent).toContain('Professions');
        expect(list.textContent).toContain('Skills');
        expect(list.textContent).not.toContain('123456');
        list.querySelector('[role="option"]').click();
        await vi.waitFor(() => expect(wrapper.emitted('search').at(-1)).toEqual(['Platform engineer']));
        expect(wrapper.emitted('location')).toBeUndefined();
        expect(filters.country_code).toBe('LT');
    });

    it('keeps the working directory on a partial failure, and exposes a full failure', async () => {
        setActivePinia(createPinia());
        const { loadSuggestions } = useKeywordSuggestions(() => ({}));
        const { signal } = new AbortController();
        const failure = new Error('Unavailable');
        respondByUrl(api.get, { [professions]: failure, [skills]: { data: [{ id: 4, name: 'Java' }] } });
        expect(await loadSuggestions('Ja', signal)).toEqual([{ value: 'Java', group: 'Skills', icon: 'skills' }]);
        respondByUrl(api.get, { [professions]: failure, [skills]: failure });
        await expect(loadSuggestions('Ja', signal)).rejects.toBe(failure);
        api.get.mockClear();
        expect(await loadSuggestions('a'.repeat(101), signal)).toEqual([]);
        expect(api.get).not.toHaveBeenCalled();
    });

    it('discards stale responses on cancellation and locale switch', async () => {
        setActivePinia(createPinia());
        const language = useLanguageStore();
        const { loadSuggestions } = useKeywordSuggestions(() => ({}));
        const pending = deferred();
        api.get.mockReturnValue(pending.promise);
        const previous = loadSuggestions('Jo', new AbortController().signal);
        language.current = 'lt';
        const request = new AbortController();
        const cancelled = loadSuggestions('Va', request.signal);
        expect(api.get).toHaveBeenCalledWith(professions, expect.objectContaining({
            params: expect.objectContaining({ locale: 'lt', q: 'Va' }), signal: request.signal,
        }));
        expect(api.get).toHaveBeenCalledWith(skills, expect.objectContaining({
            params: expect.objectContaining({ locale: 'lt', q: 'Va' }), signal: request.signal,
        }));
        request.abort();
        pending.resolve({ data: { data: [{ id: 1, name: 'Outdated' }] } });
        expect(await previous).toEqual([]);
        expect(await cancelled).toEqual([]);
    });

    it('scopes company names to the current directory and permits a different text on submit', async () => {
        respondByUrl(api.get, {
            [companies]: { data: [{ name: 'Tech Corp', slug: 'tech-corp' }] },
            '/v1/public/references/industries': { data: [] },
        });
        const router = makeRouter();
        await router.push('/companies');
        const wrapper = mount(CompanyDirectoryFilters, {
            attachTo: document.body,
            props: { filters: { verified: true, country_code: 'LT' }, busy: false, errors: {} },
            global: { plugins: [createPinia(), router], stubs: { FormLocationSelect: true } },
        });
        const input = wrapper.get('#company-directory-query[role="combobox"]');
        input.element.focus();
        await input.setValue('Tech');
        await vi.waitFor(() => expect(document.querySelector('[role="listbox"]')?.textContent).toContain('Tech Corp'));
        expect(api.get).toHaveBeenCalledWith(companies, {
            params: { q: 'Tech', country_code: 'LT', verified: '1' }, signal: expect.any(AbortSignal),
        });
        expect(wrapper.emitted('apply')).toBeUndefined();
        await input.setValue('Technical writing');
        await wrapper.get('form').trigger('submit');
        await flushPromises();
        await vi.waitFor(() => expect(wrapper.emitted('apply')).toEqual([[{
            q: 'Technical writing', country_code: 'LT', verified: true,
        }]]));
    });
});
