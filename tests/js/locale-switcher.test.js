import { beforeEach, describe, expect, it, vi } from 'vitest';
import { createPinia, setActivePinia } from 'pinia';
import { useLanguageStore } from '@/stores/language';
import api, { getApiLocale } from '@/api/client';

vi.mock('@/api/client', async (importOriginal) => ({
    ...(await importOriginal()),
    default: { get: vi.fn(), patch: vi.fn(), defaults: { headers: { common: {} } } },
}));

const active = ['en', 'ru', 'zz'].map((code) => ({ code, name: code, is_default: code === 'en' }));
const entries = (dictionary = {}) => ({ data: { data: { entries: dictionary } } });
const catalogs = import.meta.glob('../../resources/js/localization/locales/*.json', { import: 'default', eager: true });

it('ships the same interface keys and parameters in every bundled language', () => {
    const english = catalogs['../../resources/js/localization/locales/en.json'];
    const keys = Object.keys(english).sort();
    const parameters = (message) => [...new Set([...message.matchAll(/\{[\w-]+\}/g)].map(([key]) => key))].sort();

    const supported = 'de en es et fr it lt lv pl pt ru uk'.split(' ').map((code) => `${code}.json`);
    expect(Object.keys(catalogs).map((path) => path.split('/').pop())).toEqual(expect.arrayContaining(supported));
    for (const [file, catalog] of Object.entries(catalogs)) {
        expect(Object.keys(catalog).sort(), file).toEqual(keys);
        for (const key of keys) {
            expect(catalog[key].trim(), `${file} ${key}`).not.toBe('');
            expect(parameters(catalog[key]), `${file} ${key}`).toEqual(parameters(english[key]));
        }
    }
});

beforeEach(() => {
    localStorage.clear();
    sessionStorage.clear();
    document.documentElement.lang = 'en';
    setActivePinia(createPinia());
    api.get.mockReset().mockImplementation(async (path) => path === '/v1/public/languages'
        ? { data: { data: active } }
        : entries());
});

describe('interface language', () => {
    it('uses the negotiated guest language and only requests the active groups', async () => {
        api.get.mockResolvedValueOnce({ data: { data: active }, headers: { 'content-language': 'ru' } })
            .mockResolvedValueOnce({ data: { data: { groups: ['common', 'auth'], entries: { 'auth.signIn': 'Вход' } } } });
        const language = useLanguageStore();
        await language.prepare(['common', 'auth']);

        expect(language.current).toBe('ru');
        expect(language.text('auth.signIn')).toBe('Вход');
        expect(api.get).toHaveBeenLastCalledWith('/v1/public/translations/ru', expect.objectContaining({
            params: { groups: ['common', 'auth'] },
        }));
    });

    it('persists an account language and applies RTL from the language registry', async () => {
        api.get.mockResolvedValueOnce({ data: { data: [...active, { code: 'ar', direction: 'rtl' }] } });
        const language = useLanguageStore();
        await language.prepare(['common'], { id: 33, preferred_locale: 'ru' });
        expect(language.current).toBe('ru');
        await language.change('ar');

        expect(api.patch).toHaveBeenCalledWith('/v1/auth/preferences/language', { preferred_locale: 'ar' });
        expect(document.documentElement.lang).toBe('ar');
        expect(document.documentElement.dir).toBe('rtl');
    });

    it('uses the registry dynamically, prioritizes managed strings and persists the selection', async () => {
        const language = useLanguageStore();
        await language.initialize();
        expect(language.languages).toEqual(active);

        await language.change('ru');
        expect(language.text('navigation.login')).toBe('Войти');
        expect(localStorage.getItem('jobboard-locale')).toBe('ru');

        api.get.mockResolvedValueOnce(entries({ 'navigation.login': 'Configured by the administrator' }));
        await language.change('zz');
        expect(language.text('navigation.login')).toBe('Configured by the administrator');
        expect(language.text('navigation.register')).toBe('Register');
        expect(document.documentElement.lang).toBe('zz');
        expect(getApiLocale()).toBe('zz');
    });

    it('restores a saved language and falls back when the registry removes it', async () => {
        localStorage.setItem('jobboard-locale', 'ru');
        await useLanguageStore().initialize();
        expect(useLanguageStore().current).toBe('ru');

        api.get.mockResolvedValueOnce({ data: { data: [active[0]] } });
        await useLanguageStore().refresh();
        expect(useLanguageStore().current).toBe('en');
        expect(document.documentElement.lang).toBe('en');
    });

    it('uses the saved language’s bundled dictionary when the registry is offline', async () => {
        localStorage.setItem('jobboard-locale', 'ru');
        api.get.mockRejectedValue(new Error('Offline'));
        const language = useLanguageStore();

        await language.prepare(['common', 'auth']);
        expect(language.current).toBe('ru');
        expect(language.text('auth.signIn')).toBe('Войти');

        await language.prepare(['common', 'jobs']);
        expect(language.text('jobs.search.title')).toBe(catalogs['../../resources/js/localization/locales/ru.json']['jobs.search.title']);
    });

    it('restores a saved language from a later page of the registry', async () => {
        localStorage.setItem('jobboard-locale', 'ru');
        api.get.mockResolvedValueOnce({
            data: { data: [active[0]] },
            headers: { link: '</api/v1/public/languages?page=2>; rel="next"' },
        }).mockResolvedValueOnce({ data: { data: active.slice(1) } });

        const language = useLanguageStore();
        await language.initialize();

        expect(api.get).toHaveBeenNthCalledWith(2, '/v1/public/languages', expect.objectContaining({ params: { page: 2 } }));
        expect(language.languages).toEqual(active);
        expect(language.current).toBe('ru');
    });

    it('keeps the newest selection when an older response arrives later', async () => {
        const language = useLanguageStore();
        await language.initialize();
        let reply;
        api.get.mockImplementationOnce(() => new Promise((resolve) => { reply = resolve; }));
        const previous = language.change('ru');
        await language.change('zz');
        reply(entries({ 'navigation.login': 'Outdated' }));
        await previous;
        expect(language.current).toBe('zz');
        expect(language.text('navigation.login')).toBe('Log in');
        expect(localStorage.getItem('jobboard-locale')).toBe('zz');
    });

    it('preserves the applied language if the new dictionary cannot be fetched', async () => {
        const language = useLanguageStore();
        await language.initialize();
        api.get.mockRejectedValueOnce(new Error('Unavailable'));
        await expect(language.change('ru')).rejects.toThrow('Unavailable');
        expect(language.current).toBe('en');
        expect(language.pending).toBeNull();
    });

    it('revalidates only the groups affected by a publication and replaces removed entries', async () => {
        api.get.mockResolvedValueOnce({ data: { data: active } }).mockResolvedValueOnce({ data: { data: {
            groups: ['common', 'auth'],
            group_revisions: [{ group: 'common', revision: 'abc' }, { group: 'auth', revision: 'one' }],
            entries: { 'auth.signIn': 'Sign in', 'auth.staleFixture': 'Previous override' },
        } } });
        const language = useLanguageStore();
        await language.prepare(['common', 'auth']);
        api.get.mockResolvedValueOnce({ data: { data: { groups: [
            { group: 'common', revision: 'abc' }, { group: 'auth', revision: 'two' },
        ] } } }).mockResolvedValueOnce({ data: { data: {
            groups: ['auth'], group_revisions: [{ group: 'auth', revision: 'two' }], entries: { 'auth.signIn': 'Enter' },
        } } });

        await language.revalidate();

        expect(language.text('auth.signIn')).toBe('Enter');
        expect(language.text('auth.staleFixture')).toBeUndefined();
        expect(api.get).toHaveBeenLastCalledWith('/v1/public/translations/en', expect.objectContaining({ params: { groups: ['auth'] }, fresh: true }));
    });
});
