import { VueQueryPlugin, QueryClient } from '@tanstack/vue-query';
import { flushPromises, mount } from '@vue/test-utils';
import { createPinia, setActivePinia } from 'pinia';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { makeRouter } from '../helpers';
import { useAuthStore } from '@/stores/auth';
import AdminTranslationWorkspace from '@/modules/admin/pages/AdminTranslationWorkspace.vue';

const request = vi.hoisted(() => ({ get: vi.fn(), post: vi.fn(), put: vi.fn() }));

vi.mock('@/api/admin', () => ({ adminApi: request }));

const missing = {
    key: 'navigation.admin.translations', locale: 'lt', group: 'navigation', domain: 'frontend',
    source_text: 'Translations', published_text: null, text: null, status: 'missing', source: null, revision: 0,
    updated_at: null, comment: null, updated_by: null, reviewed_by: null, published_at: null,
};
const draft = {
    key: missing.key, locale: missing.locale, text: 'Vertimai', status: 'draft', source: 'manual',
    revision: 1, previous_status: 'missing', previous_text: null, updated_at: null, comment: null,
    updated_by: 8, reviewed_by: null, published_at: null,
};

const overview = {
    total_keys: 1, active_languages: 1, inactive_languages: 0,
    groups: ['navigation'], domains: ['frontend', 'enums'],
    languages: [{ code: 'lt', name: 'Lietuvių', active: true, is_default: true, total: 1,
        translated: 0, missing: 1, draft: 0, machine_translated: 0, needs_review: 0, approved: 0, published: 0, outdated: 0, rejected: 0, enum_missing: 1,
        coverage: { frontend: { total: 1, translated: 0 }, enums: { total: 1, translated: 0 } } }],
};

async function open(abilities: string[]) {
    const pinia = createPinia();
    setActivePinia(pinia);
    useAuthStore().setUser({ id: 8, name: 'Translator', email: 'translator@example.test', cabinet: 'admin', abilities });
    const router = makeRouter();
    await router.push('/admin/translations');
    await router.isReady();
    const wrapper = mount(AdminTranslationWorkspace, {
        attachTo: document.body,
        global: { plugins: [pinia, router, [VueQueryPlugin, { queryClient: new QueryClient() }]] },
    });
    await flushPromises();

    return wrapper;
}

beforeEach(() => {
    vi.resetAllMocks();
    request.get.mockImplementation(async (path: string) => {
        if (path.endsWith('/overview')) return { data: overview };
        if (path.endsWith('/history')) return { data: [], meta: { current_page: 1, last_page: 1, total: 0 } };
        return { data: [missing], meta: { current_page: 1, last_page: 1, total: 1 } };
    });
});

describe('Translation workspace', () => {
    it('saves and submits the latest draft using its new revision without exposing a publication action', async () => {
        request.put.mockResolvedValue({ data: draft });
        request.post.mockResolvedValue({ data: { ...draft, status: 'needs_review', revision: 2 } });
        const wrapper = await open(['translations.view', 'translations.edit', 'translations.review']);
        await vi.waitFor(() => expect(wrapper.find('[data-test="translation-open"]').exists()).toBe(true));
        await wrapper.get('[data-test="translation-open"]').trigger('click');
        await flushPromises();

        const dialog = () => document.querySelector('[data-test="translation-editor"]')?.closest('[role="dialog"]') ?? null;
        await vi.waitFor(() => expect(dialog()).not.toBeNull());
        const input = dialog()!.querySelector('textarea')!;
        input.value = 'Vertimai';
        input.dispatchEvent(new Event('input'));
        await flushPromises();
        (dialog()!.querySelector('[data-test="translation-save"]') as HTMLButtonElement).click();
        await vi.waitFor(() => expect(request.put).toHaveBeenCalledWith(
            '/v1/admin/translation-workspace/drafts', expect.objectContaining({ locale: 'lt', key: missing.key, text: 'Vertimai', expected_revision: 0 }),
            expect.anything(),
        ));

        await vi.waitFor(() => expect(dialog()!.querySelector('[data-test="translation-review"]')).not.toBeNull());
        expect(dialog()!.textContent).toContain(missing.source_text);
        expect(dialog()!.querySelector('[data-test="translation-publish"]')).toBeNull();
        (dialog()!.querySelector('[data-test="translation-review"]') as HTMLButtonElement).click();
        await vi.waitFor(() => expect(request.post).toHaveBeenCalledWith(
            '/v1/admin/translation-workspace/review', expect.objectContaining({ locale: 'lt', key: missing.key, expected_revision: 1 }),
            expect.anything(),
        ));
    });

    it('opens the missing Enum queue with both constraints on the server request', async () => {
        const wrapper = await open(['translations.view']);
        await vi.waitFor(() => expect(wrapper.find('[data-test="translation-open"]').exists()).toBe(true));
        await wrapper.get('[data-test="translation-enums"]').trigger('click');
        await vi.waitFor(() => expect(request.get).toHaveBeenLastCalledWith(
            '/v1/admin/translation-workspace', expect.objectContaining({ params: expect.objectContaining({ locale: 'lt', domain: 'enums', status: 'missing', page: 1 }) }),
        ));
    });
});
