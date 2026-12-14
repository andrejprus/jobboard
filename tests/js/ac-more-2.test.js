import { describe, expect, it, vi } from 'vitest';
import { adminApi } from '@/api/admin';
import { searchDebounceMs } from '@/composables/searchDebounce';
import { TranslationPermission } from '@/generated/enums';
import AdminContentView from '@/modules/admin/pages/AdminContentView.vue';
import AdminReferenceView from '@/modules/admin/pages/AdminReferenceView.vue';
import AdminTranslationTerminology from '@/modules/admin/pages/AdminTranslationTerminology.vue';
import { useLanguageStore } from '@/stores/language';
import { deferred, flushPromises, mountPage, networkError } from './helpers';

const languages = [{ code: 'en', name: 'English' }, { code: 'lt', name: 'Lietuvių' }];
const options = () => Array.from(document.querySelectorAll('.form-autocomplete-panel .form-option'), row => row.textContent.trim());

async function openPage(component, path, ability) {
    const { wrapper, auth } = await mountPage(component, {
        path, attachTo: document.body, user: { id: 5, role: 'admin', abilities: [ability] },
        before: () => { useLanguageStore().languages = languages; },
        stubs: { UiDataTable: true },
    });
    const input = wrapper.get('input[name="q"]');
    input.element.focus();
    expect(input.attributes('role')).toBe('combobox');
    return { wrapper, input, auth };
}

async function chooseFirst(input) {
    await input.trigger('keydown', { key: 'ArrowDown' });
    await input.trigger('keydown', { key: 'Enter' });
    await flushPromises();
}

describe('admin search suggestions', () => {
    it('uses only visible titles matching the filters and submits both title and free text to the full content search', async () => {
        const get = vi.spyOn(adminApi, 'get').mockResolvedValue({ data: [
            { locale: 'lt', title: 'Darbo sąlygos', published_at: '2025-01-01', body: 'Darbo tekstas', slug: 'darbo' },
            { locale: 'lt', title: 'Darbo skelbimai', published_at: null },
            { locale: 'en', title: 'Darbo portal', published_at: '2025-01-01' },
        ] });
        const { wrapper, input } = await openPage(AdminContentView, '/admin/content', 'admin.moderation');
        await wrapper.get('select[name="locale"]').setValue('lt');
        await wrapper.get('select[name="status"]').setValue('published');
        await input.setValue('Darbo');
        await flushPromises();
        expect(options()).toEqual(['Darbo sąlygos']);
        await input.trigger('keydown', { key: 'Enter' });
        expect(input.element.value).toBe('Darbo');
        await wrapper.get('summary').trigger('click');
        const title = wrapper.get('input[name="title"]');
        title.element.focus();
        await title.setValue('saly');
        await chooseFirst(title);
        expect(title.element.value).toBe('Darbo sąlygos');
        expect(get).toHaveBeenCalledTimes(1);
        await wrapper.get('form').trigger('submit');
        await flushPromises();
        expect(get).toHaveBeenLastCalledWith('/v1/admin/content', expect.objectContaining({
            params: { page: 1, q: 'Darbo', title: 'Darbo sąlygos', status: 'published', locale: 'lt' },
        }));
        await wrapper.get('[data-input-action="clear"]').trigger('click');
        await flushPromises();
        expect(get).toHaveBeenLastCalledWith('/v1/admin/content', expect.objectContaining({
            params: { page: 1, title: 'Darbo sąlygos', status: 'published', locale: 'lt' },
        }));
    });

    it('reuses the debounced reference query, keeps code searches and refreshes the visible label on locale change', async () => {
        const entry = { code: '251203', name: 'Developer', labels: { en: 'Developer', lt: 'Programuotojas' } };
        const get = vi.spyOn(adminApi, 'get').mockImplementation(async path =>
            path === '/v1/admin/references' ? { data: ['categories'] } : { data: [entry] });
        const { input, auth } = await openPage(AdminReferenceView, '/admin/references', 'admin.references');
        get.mockClear();
        vi.useFakeTimers({ toFake: ['setTimeout', 'clearTimeout'] });
        await input.setValue('251203');
        expect(input.attributes('aria-busy')).toBe('true');
        expect(options()).toEqual([]);
        await vi.advanceTimersByTimeAsync(searchDebounceMs);
        await flushPromises();
        expect(get).toHaveBeenCalledTimes(1);
        expect(get).toHaveBeenLastCalledWith('/v1/admin/references/categories', expect.objectContaining({
            params: expect.objectContaining({ q: entry.code, locale: 'en' }),
        }));
        expect(options()).toEqual(['Developer']);
        useLanguageStore().current = 'lt';
        await flushPromises();
        expect(input.element.value).toBe(entry.code);
        expect(options()).toEqual(['Programuotojas']);
        await chooseFirst(input);
        expect(get).toHaveBeenLastCalledWith('/v1/admin/references/categories', expect.objectContaining({
            params: expect.objectContaining({ q: 'Programuotojas', locale: 'lt' }),
        }));
        await input.trigger('keydown', { key: 'ArrowDown' });
        await flushPromises();
        expect(options()).toEqual(['Programuotojas']);
        auth.user.abilities = [];
        await flushPromises();
        expect(options()).toEqual([]);
    });

    it('offers source and preferred terms only for the current target language and clears old results while reloading', async () => {
        const next = deferred();
        const get = vi.spyOn(adminApi, 'get')
            .mockResolvedValueOnce({ data: languages.map(row => ({ ...row, available_as_target: true })) })
            .mockResolvedValueOnce({ data: [
                { target_locale: 'lt', source_term: 'Interview', preferred_translation: 'Pokalbis', notes: 'Internal' },
            ] })
            .mockReturnValueOnce(next.promise);
        const { wrapper, input } = await openPage(AdminTranslationTerminology, '/admin/translation-terminology', TranslationPermission.View);
        await input.trigger('keydown', { key: 'ArrowDown' });
        await flushPromises();
        expect(options()).toEqual(['Interview', 'Pokalbis']);
        await wrapper.get('select[name="target_locale"]').setValue('en');
        await flushPromises();
        expect(options()).toEqual([]);
        expect(get).toHaveBeenLastCalledWith('/v1/admin/translation-terminology/glossary', expect.objectContaining({
            params: { target_locale: 'en', q: '', page: 1 },
        }));
        await input.setValue('po');
        expect(options()).toEqual([]);
        next.resolve({ data: [{ target_locale: 'en', source_term: 'Pozicija', preferred_translation: 'Position' }] });
        await flushPromises();
        expect(options()).toEqual(['Pozicija', 'Position']);
        await chooseFirst(input);
        expect(input.element.value).toBe('Pozicija');
        get.mockRejectedValueOnce(networkError());
        await wrapper.get('form').trigger('submit');
        await flushPromises();
        expect(get).toHaveBeenLastCalledWith('/v1/admin/translation-terminology/glossary', expect.objectContaining({
            params: { target_locale: 'en', q: 'Pozicija', page: 1 },
        }));
        await input.trigger('keydown', { key: 'ArrowDown' });
        await flushPromises();
        expect(options()).toEqual([]);
        expect(input.element.value).toBe('Pozicija');
    });
});
