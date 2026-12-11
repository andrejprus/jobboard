import { QueryClient, VueQueryPlugin } from '@tanstack/vue-query';
import { flushPromises, mount } from '@vue/test-utils';
import { createPinia, setActivePinia } from 'pinia';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { TranslationDomain, TranslationPermission, TranslationStatus } from '@/generated/enums';
import { useAuthStore } from '@/stores/auth';
import TranslationEditor from '@/modules/admin/translation-workspace/TranslationEditor.vue';
import type { TranslationRow } from '@/modules/admin/translation-workspace/api';

const api = vi.hoisted(() => ({ get: vi.fn(), post: vi.fn(), put: vi.fn() }));
vi.mock('@/api/admin', () => ({ adminApi: api }));

const row: TranslationRow = {
    key: 'jobs.search.total', locale: 'lt', group: 'jobs', domain: TranslationDomain.Frontend,
    source_text: 'Vacancies found: {count}', text: null, published_text: 'Rasta laisvų vietų: {count}',
    status: TranslationStatus.Missing, revision: 0, source: null, comment: null, updated_at: null,
    updated_by: null, reviewed_by: null, published_at: null,
};

async function open(current: TranslationRow, abilities = [TranslationPermission.View, TranslationPermission.Edit]) {
    const pinia = createPinia();
    setActivePinia(pinia);
    useAuthStore().setUser({ id: 8, cabinet: 'admin', abilities });
    mount(TranslationEditor, {
        props: { row: current, languages: [] },
        attachTo: document.body,
        global: { plugins: [pinia, [VueQueryPlugin, { queryClient: new QueryClient() }]] },
    });
    await flushPromises();
    return document.querySelector<HTMLElement>('[data-test="translation-editor"]')!;
}

const field = (editor: HTMLElement) => editor.querySelector<HTMLTextAreaElement>('#translation-text')!;
const click = (node: HTMLElement, test: string) => node.querySelector<HTMLButtonElement>(`[data-test="${test}"]`)!.click();

beforeEach(() => {
    vi.resetAllMocks();
    api.get.mockResolvedValue({ data: [{ id: 5, source_locale: 'en', target_locale: 'lt', source_term: 'Vacancies',
        preferred_translation: 'Laisvos vietos', context: 'Jobs', notes: 'Public results', alternatives: [], forbidden: [], is_required: true }],
    meta: { current_page: 1, last_page: 1, total: 1 } });
    api.post.mockResolvedValue({ data: [{ key: row.key, domain: row.domain, source_text: row.source_text, target_text: 'Peržiūrėta: {count}' }] });
});
afterEach(() => vi.restoreAllMocks());

describe('Translation editor context', () => {
    it('loads exact reviewed memory and glossary context on demand, and only explicit actions change the unsaved draft', async () => {
        const editor = await open(row);
        expect(api.get).not.toHaveBeenCalled();
        expect(api.post).not.toHaveBeenCalled();
        click(editor, 'translation-suggestions-open');
        await vi.waitFor(() => expect(editor.querySelector('[data-test="translation-use-memory"]')).not.toBeNull());
        expect(api.get).toHaveBeenCalledWith('/v1/admin/translation-terminology/glossary', expect.objectContaining({ params: {
            target_locale: 'lt', source_key: row.key, page: 1,
        } }));
        expect(api.post).toHaveBeenCalledWith('/v1/admin/translation-terminology/memory', {
            target_locale: 'lt', source_text: row.source_text, domain: row.domain,
        }, expect.anything());
        expect(field(editor).value).toBe('');
        click(editor, 'translation-use-memory');
        await flushPromises();
        expect(field(editor).value).toBe('Peržiūrėta: {count}');
        field(editor).setSelectionRange(0, 10);
        click(editor, 'translation-insert-term');
        await flushPromises();
        expect(field(editor).value).toBe('Laisvos vietos: {count}');
        expect(api.put).not.toHaveBeenCalled();
        expect(api.post).toHaveBeenCalledTimes(1);
    });

    it('interpolates plural sample values and renders markup as literal text inside the RTL preview only', async () => {
        const editor = await open({ ...row, locale: 'ar', text: '<em>{name}</em> — {count} نتيجة | <em>{name}</em> — {count} نتائج' });
        click(editor, 'translation-preview-open');
        await vi.waitFor(() => expect(editor.querySelector('[data-test="translation-preview-surface"]')).not.toBeNull());
        const surface = editor.querySelector<HTMLElement>('[data-test="translation-preview-surface"]')!;
        expect(surface.getAttribute('lang')).toBe('ar');
        expect(surface.getAttribute('dir')).toBe('rtl');
        const name = editor.querySelector<HTMLInputElement>('[data-test="translation-preview-name"]')!;
        name.value = 'ليلى';
        name.dispatchEvent(new Event('input'));
        const count = editor.querySelector<HTMLInputElement>('[data-test="translation-preview-count"]')!;
        count.value = '3';
        count.dispatchEvent(new Event('input'));
        await flushPromises();
        expect(surface.textContent).toContain('<em>ليلى</em> — 3 نتائج');
        expect(surface.querySelector('em')).toBeNull();
        expect(field(editor).value).toContain('{name}');
        expect(api.put).not.toHaveBeenCalled();
    });

    it('opts into similar results, shows their original context, and inserts only into the local draft', async () => {
        api.post.mockResolvedValueOnce({ data: [] }).mockResolvedValueOnce({ data: [{
            key: 'jobs.search.variants', domain: row.domain, source_text: 'Other vacancies found: {count}',
            target_text: 'Kitos laisvos vietos: {count}', match: 'similar', score: 81,
        }] });
        const editor = await open(row);
        click(editor, 'translation-suggestions-open');
        await vi.waitFor(() => expect(api.post).toHaveBeenCalledTimes(1));
        const toggle = editor.querySelector<HTMLInputElement>('[data-test="translation-memory-include-similar"]')!;
        expect(toggle.checked).toBe(false);
        toggle.checked = true;
        toggle.dispatchEvent(new Event('change', { bubbles: true }));
        await vi.waitFor(() => expect(editor.querySelector('[data-test="translation-memory-similar"]')).not.toBeNull());
        expect(api.post).toHaveBeenLastCalledWith('/v1/admin/translation-terminology/memory', {
            target_locale: 'lt', source_text: row.source_text, domain: row.domain, include_similar: true,
        }, expect.anything());
        expect(editor.textContent).toContain('Other vacancies found: {count}');
        expect(field(editor).value).toBe('');
        click(editor, 'translation-use-memory');
        await flushPromises();
        expect(field(editor).value).toBe('Kitos laisvos vietos: {count}');
        expect(api.post).toHaveBeenCalledTimes(2);
        expect(api.put).not.toHaveBeenCalled();
    });

    it('shows both sources to read-only reviewers without exposing draft insertion controls', async () => {
        const editor = await open(row, [TranslationPermission.View]);
        click(editor, 'translation-suggestions-open');
        await vi.waitFor(() => expect(editor.textContent).toContain('Laisvos vietos'));
        expect(editor.textContent).toContain('Peržiūrėta: {count}');
        expect(editor.querySelector('[data-test="translation-use-memory"]')).toBeNull();
        expect(editor.querySelector('[data-test="translation-insert-term"]')).toBeNull();
        expect(field(editor).readOnly).toBe(true);
    });
});
