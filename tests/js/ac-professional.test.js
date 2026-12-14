import { createPinia, setActivePinia } from 'pinia';
import { ref, defineComponent, h } from 'vue';
import { describe, expect, it, vi } from 'vitest';
import { useProfessionalSuggestions } from '@/components/forms/useProfessionalSuggestions';
import { useLanguageStore } from '@/stores/language';
import { useCompanyLookup } from '@/composables/candidateWorkspace';
import api from '@/api/client';
import { deferred, mountPage } from './helpers';

vi.mock('@/api/client', async (original) => ({ ...await original(), default: { get: vi.fn() } }));

describe('professional suggestions', () => {
    it('sends the selected field context and exposes only localized names', async () => {
        setActivePinia(createPinia());
        const language = useLanguageStore();
        language.current = 'lt';
        const profession = ref(28);
        const category = ref(4);
        const { forField, loadTitles, titleScope } = useProfessionalSuggestions({
            profession: () => profession.value,
            filters: () => ({ category_id: category.value, subcategory_id: 7 }),
        });
        const { signal } = new AbortController();
        const context = titleScope.value;
        api.get.mockResolvedValue({ data: { data: [{ id: 8, name: 'Advokatas', code: '123456' }] } });
        expect(await loadTitles('advo', signal)).toEqual(['Advokatas']);
        expect(api.get).toHaveBeenLastCalledWith('/v1/public/references/professions', {
            params: { locale: 'lt', q: 'advo', group_names: 1, category_ids: [4], subcategory_ids: [7] }, signal,
        });
        category.value = 6;
        expect(titleScope.value).not.toBe(context);
        const specialization = forField('specialization');
        await specialization.loadSuggestions('in', signal);
        expect(api.get).toHaveBeenLastCalledWith('/v1/public/references/positions', {
            params: { locale: 'lt', q: 'in', parent_id: 28, include_narrower: 1 }, signal,
        });
        profession.value = 31;
        expect(forField('specialization').contextKey).not.toBe(specialization.contextKey);
        language.current = 'en';
        await forField('certificate').loadSuggestions('crm', signal);
        expect(api.get).toHaveBeenLastCalledWith('/v1/public/references/certifications', {
            params: { locale: 'en', q: 'crm' }, signal,
        });
        expect(forField('profession_code')).toBeUndefined();
        expect(forField('phone')).toBeUndefined();
        const calls = api.get.mock.calls.length;
        expect(await loadTitles('👩'.repeat(101), signal)).toEqual([]);
        expect(api.get).toHaveBeenCalledTimes(calls);
    });

    it('rejects late manual lookups even when the new resume uses the identical search string', async () => {
        const scope = ref('user1/resume1');
        const a = deferred();
        const b = deferred();
        const request = vi.fn().mockReturnValueOnce(a.promise).mockReturnValueOnce(b.promise);
        let state;
        const { wrapper } = await mountPage(defineComponent({
            setup() {
                state = useCompanyLookup(request, () => scope.value);
                return () => h('div');
            },
        }));
        state.search.value = 'Studio';
        const first = state.lookup();
        scope.value = 'user1/resume2';
        expect(state.search.value).toBe('');
        state.search.value = 'Studio';
        const second = state.lookup();
        a.reject(new Error('stale request'));
        await first;
        expect(state.pending.value).toBe(true);
        expect(state.issue.value).toBe('');
        b.resolve({ data: [{ id: 21, name: 'Studio' }] });
        await second;
        expect(state.results.value).toEqual([{ id: 21, name: 'Studio' }]);
        state.selectedCompany.value = 21;
        scope.value = 'user2/resume1';
        expect(state.selectedCompany.value).toBeNull();
        expect(state.results.value).toEqual([]);
        wrapper.unmount();
    });
});
