import { expect, test } from '@playwright/test';
import { selectInterfaceLanguage, openInterfaceLanguages, flagAssetPattern } from './helpers';

test.use({ serviceWorkers: 'block' });

function expand(message) {
    return message.split(' | ').map((form) => {
        if (!/\p{L}/u.test(form.replace(/\{[\w-]+\}/gu, ''))) return form;
        const phrase = ' إعدادات عملية التوظيف';
        const length = [...form].length;
        return form + phrase.repeat(Math.ceil(length / (2 * [...phrase].length)));
    }).join(' | ');
}

async function expectViewportWidth(page) {
    const layout = await page.evaluate(() => {
        const { scrollWidth, clientWidth } = document.documentElement;
        const overflow = Math.max(0, scrollWidth - clientWidth);
        const crossing = overflow === 0 ? [] : [...document.querySelectorAll('body *')].filter((element) => {
            const rect = element.getBoundingClientRect();
            return rect.width && (rect.left < -1 || rect.right > clientWidth + 1);
        }).slice(0, 15).map((element) => element.outerHTML.slice(0, 240));
        return { overflow, crossing };
    });
    expect(layout).toEqual({ overflow: 0, crossing: [] });
}

test('the language picker loads a managed RTL dictionary and preserves the published vacancy title', async ({ page }) => {
    const response = await page.request.get('/api/v1/public/jobs?q=Platform%20Engineer%20E2E');
    expect(response.ok()).toBe(true);
    const { data: [job] } = await response.json();
    const registry = '**/api/v1/public/languages';
    await page.route(/\/(?:jobs(?:\/[^?]*)?)?(?:\?|$)/u, async (route) => {
        if (!route.request().isNavigationRequest()) return route.continue();
        const original = await route.fetch();
        const body = (await original.text()).replace(/<script id="public-languages" type="application\/json">[^<]*<\/script>/u, '');
        await route.fulfill({ response: original, body });
    });
    await page.route(registry, async (route) => {
        const original = await route.fetch();
        const body = await original.json();
        body.data.push({ code: 'ar', name: 'Arabic', native_name: 'العربية', direction: 'rtl' });
        body.data.push({ code: 'pt-BR', name: 'Brazilian Portuguese', native_name: 'Português do Brasil' });
        await route.fulfill({ json: body, headers: { 'content-language': 'en' } });
    });
    let expandedTitle;
    const translated = /\/api\/v1\/public\/translations\/ar\?/u;
    await page.route(translated, async (route) => {
        const url = new URL(route.request().url());
        url.pathname = '/api/v1/public/translations/en';
        const original = await route.fetch({ url: url.href, headers: { 'accept-language': 'en' } });
        const body = await original.json();
        const { entries } = body.data;
        if (entries['home.title']) {
            expandedTitle = expand(entries['home.title']);
            expect([...expandedTitle].length).toBeGreaterThanOrEqual(Math.ceil([...entries['home.title']].length * 1.5));
        }
        body.data.entries = Object.fromEntries(Object.entries(entries).map(([key, value]) => [key, expand(value)]));
        body.data.plural_locales = Object.fromEntries(Object.keys(entries).map((key) => [key, 'en']));
        await route.fulfill({ json: body, headers: { 'content-language': 'ar' } });
    });

    await page.setViewportSize({ width: 320, height: 720 });
    await page.goto('/');
    const language = page.getByTestId('footer-language');
    const menu = await openInterfaceLanguages(language);
    const arabicOption = menu.getByRole('menuitemradio', { name: 'العربية', exact: true });
    const arabic = arabicOption.getByText('العربية', { exact: true });
    await expect(arabic).toHaveText('العربية');
    await expect(arabic).toHaveAttribute('lang', 'ar');
    await expect(arabic).toHaveAttribute('dir', 'rtl');
    await expect(arabicOption.locator('.ui-country-flag')).toHaveAttribute('src', flagAssetPattern('eg'));
    await expect(menu.getByRole('menuitemradio', { name: 'Português do Brasil', exact: true })
        .locator('.ui-country-flag')).toHaveAttribute('src', flagAssetPattern('br'));
    await selectInterfaceLanguage(language, 'ar');
    await expect(page.locator('html')).toHaveAttribute('dir', 'rtl');
    await expect(page.locator('html')).toHaveAttribute('lang', 'ar');
    await expect(page.locator('#home-title')).toHaveText(expandedTitle);
    await expectViewportWidth(page);

    await page.goto('/jobs?q=Platform%20Engineer%20E2E');
    await expect(page.locator('html')).toHaveAttribute('dir', 'rtl');
    await expect(page.getByRole('heading', { name: job.title, exact: true })).toBeVisible();
    await expectViewportWidth(page);

    await page.goto('/register/candidate');
    const registrationLocale = page.locator('#preferred_locale option[value="ar"]');
    await expect(registrationLocale).toHaveText('العربية');
    await expect(registrationLocale).toHaveAttribute('dir', 'rtl');
    await expectViewportWidth(page);
});
