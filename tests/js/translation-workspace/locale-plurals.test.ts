import { mount } from '@vue/test-utils';
import { AxiosHeaders } from 'axios';
import { createPinia, setActivePinia } from 'pinia';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import api from '@/api/client';
import { TranslationDomain, TranslationStatus } from '@/generated/enums';
import { createInterfaceI18n, messageFunctions } from '@/localization/messages';
import { previewMessage } from '@/localization/translationPreview';
import TranslationPreview from '@/modules/admin/translation-workspace/TranslationPreview.vue';
import type { TranslationRow } from '@/modules/admin/translation-workspace/api';
import { useLanguageStore } from '@/stores/language';

vi.mock('@/api/client', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@/api/client')>()),
    default: { get: vi.fn(), patch: vi.fn(), defaults: { headers: { common: {} } } },
}));

const response = (data: unknown, headers = new AxiosHeaders()) => ({ data: { data }, status: 200, headers });
const get = vi.mocked(api.get);
const phrase = 'notifications.unreadCount';
const french = '{count} notification | {count} notifications (million) | {count} notifications';

beforeEach(() => {
    localStorage.clear();
    sessionStorage.clear();
    setActivePinia(createPinia());
    get.mockReset();
});

describe('dynamic catalog plurals', () => {
    it.each([
        ['de', 'one | other', 0, 'other'],
        ['en', 'one | other', 1, 'one'],
        ['es', 'one | many | other', 2, 'other'],
        ['et', 'one | other', 2, 'other'],
        ['fr', 'one | many | other', 0, 'one'],
        ['it', 'one | many | other', 1, 'one'],
        ['lt', 'one | few | many | other', 1.5, 'many'],
        ['lv', 'zero | one | other', 10, 'zero'],
        ['pl', 'one | few | many | other', 21, 'many'],
        ['pt', 'one | many | other', 0, 'one'],
        ['ru', 'one | few | many | other', 22, 'few'],
        ['uk', 'one | few | many | other', 1.5, 'other'],
        ['pt-PT', 'one | many | other', 0, 'other'],
        ['sr-Latn', 'one | few | other', 22, 'few'],
        ['ar', 'zero | one | two | few | many | other', 11, 'many'],
        ['sl', 'one | two | few | other', 1.5, 'few'],
        ['he', 'one | two | other', 2, 'two'],
        ['nn-NO', 'one | other', 5, 'other'],
        ['zh-Hant-TW', '{count} 通知', 2, '2 通知'],
        ['no-not@locale', 'one | other', 1, 'one'],
    ])('selects the branch of %s for %s / %i', (locale, forms, count, expected) => {
        const i18n = createInterfaceI18n().global;
        i18n.setLocaleMessage(locale, messageFunctions({ sample: forms }, locale));
        expect(i18n.t('sample', { count }, { locale })).toBe(expected);
    });

    it('keeps Vue legacy zero/one/other branch meaning for positional messages', () => {
        const i18n = createInterfaceI18n().global;
        const message = 'No jobs | {count} job | {count} jobs';
        i18n.setLocaleMessage('en', messageFunctions({ sample: message }, 'en'));
        expect([0, '1', '2', 1.5, -2].map(count => i18n.t('sample', { count })))
            .toEqual(['No jobs', '1 job', '2 jobs', '1.5 jobs', '-2 jobs']);
        expect(i18n.t('sample', { count: 'not a number' })).toBe('No jobs | not a number job | not a number jobs');
    });

    it('keeps the catalog order when an older ICU omits the Romance many category', () => {
        const NativePluralRules = Intl.PluralRules;
        const rules = vi.spyOn(Intl, 'PluralRules').mockImplementation(class OlderPluralRules extends NativePluralRules {
            override resolvedOptions() {
                const options = super.resolvedOptions();
                return { ...options, pluralCategories: options.pluralCategories.filter(category => category !== 'many') };
            }

            override select(number: number) {
                const category = super.select(number);
                return category === 'many' ? 'other' : category;
            }
        });
        try {
            const i18n = createInterfaceI18n().global;
            i18n.setLocaleMessage('fr', messageFunctions({ sample: french }, 'fr'));
            expect(i18n.t('sample', { count: 1 }, { locale: 'fr' })).toBe('1 notification');
            expect(i18n.t('sample', { count: 2 }, { locale: 'fr' })).toBe('2 notifications');
        } finally {
            rules.mockRestore();
        }
    });

    it('uses the fallback source locale for fetched groups and discards stale provenance on revalidation', async () => {
        get.mockResolvedValueOnce(response([{ code: 'de-CH', name: 'Deutsch', is_default: true }], new AxiosHeaders({ 'content-language': 'de-CH' })))
            .mockResolvedValueOnce(response({
                groups: ['notifications'], entries: { [phrase]: french }, plural_locales: { [phrase]: 'fr' },
                group_revisions: [{ group: 'notifications', revision: 'fallback' }],
            }));
        const language = useLanguageStore();
        await language.prepare(['notifications']);
        expect(language.text(phrase, undefined, { count: 1 })).toBe('1 notification');
        expect(language.text(phrase, undefined, { count: 0 })).toBe('0 notification');

        get.mockResolvedValueOnce(response({ groups: [{ group: 'notifications', revision: 'selected' }] }))
            .mockResolvedValueOnce(response({
                groups: ['notifications'], entries: { [phrase]: french }, group_revisions: [{ group: 'notifications', revision: 'selected' }],
            }));
        await language.revalidate();
        expect(language.text(phrase, undefined, { count: 0 })).toBe('0 notification');
        expect(language.text(phrase, undefined, { count: 1 })).toBe('1 notifications (million)');
    });
});

describe('isolated translation preview', () => {
    it('handles Laravel exact and inclusive open ranges plus named capitalization', () => {
        const message = '{0}No updates for :Name|[1,2]:count update for :name|[3,*]:count updates for :NAME';
        const preview = previewMessage(message, 'en', 'laravel_plural');
        expect(preview.names).toEqual(['name', 'count']);
        expect(preview.hasCount).toBe(true);
        expect([0, 1, 2, 3].map(count => preview.render({ name: 'aistė' }, count)))
            .toEqual(['No updates for Aistė', '1 update for aistė', '2 update for aistė', '3 updates for AISTĖ']);
    });

    it('renders selection and placeholders without interpreting draft markup as HTML', async () => {
        const row: TranslationRow = {
            key: 'notifications.reset_password.expiry', locale: 'ru', group: 'notifications', domain: TranslationDomain.Notifications,
            message_format: 'laravel_plural', source_text: ':count minute|:count minutes', text: null, published_text: null,
            status: TranslationStatus.Draft, revision: 1, source: null, comment: null, updated_at: null,
            updated_by: null, reviewed_by: null, published_at: null,
        };
        const draft = ':count минута|:count минуты|<em>:count минут</em>';
        const wrapper = mount(TranslationPreview, { props: { row, text: draft } });
        const input = wrapper.get('[data-test="translation-preview-count"]');
        await input.setValue('21');
        expect(wrapper.get('[data-test="translation-preview-surface"]').text()).toBe('21 минута');
        await input.setValue('5');
        const output = wrapper.get('[data-test="translation-preview-surface"]');
        expect(output.text()).toBe('<em>5 минут</em>');
        expect(output.find('em').exists()).toBe(false);
    });
});
