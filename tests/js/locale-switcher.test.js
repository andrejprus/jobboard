import { beforeEach, describe, expect, it, vi } from 'vitest';
import { createPinia, setActivePinia } from 'pinia';
import { useLanguageStore } from '@/stores/language';
import api from '@/services/api';

vi.mock('@/services/api', () => ({
    default: { get: vi.fn(), defaults: { headers: { common: {} } } },
}));

const active = ['en', 'ru', 'zz'].map((code) => ({ code, name: code, is_default: code === 'en' }));
const entries = (dictionary = {}) => ({ data: { data: { entries: dictionary } } });
const catalogs = import.meta.glob('../../resources/js/locales/*.json', { import: 'default', eager: true });

it('ships the same interface keys and parameters in every bundled language', () => {
    const english = catalogs['../../resources/js/locales/en.json'];
    const keys = Object.keys(english).sort();
    const parameters = (message) => [...message.matchAll(/\{\w+\}/g)].map(([key]) => key).sort();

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
        expect(api.defaults.headers.common['Accept-Language']).toBe('zz');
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
});
