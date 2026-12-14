import { openJobPicker, applyJobPicker } from './job-picker.js';
import { readFileSync } from 'node:fs';
import { expect, test } from '@playwright/test';
import { sessionHeaders, signIn, selectInterfaceLanguage, openInterfaceLanguages, flagAssetPattern } from './helpers';
import { pageAddress } from './page-address';

const supported = ['en', 'lt', 'lv', 'et', 'ru', 'pl', 'uk', 'de', 'fr', 'es', 'it', 'pt'];
const dictionary = (locale) => JSON.parse(readFileSync(new URL(`../../resources/js/localization/locales/${locale}.json`, import.meta.url), 'utf8'));
const selector = (page) => page.getByTestId('interface-language');

async function chooseLanguage(page, locale) {
    await expect(selector(page)).toBeVisible();
    await selectInterfaceLanguage(selector(page), locale);
    await expect(page.locator('html')).toHaveAttribute('lang', locale);
}

test.afterEach(async ({ page }) => {
    const csrf = (await page.context().cookies()).find(({ name }) => name === 'XSRF-TOKEN');
    if (!csrf) return;

    const headers = sessionHeaders(page);
    const account = await page.request.get('/api/user', { headers });
    if (account.status() === 401) return;
    expect(account.ok()).toBe(true);

    const reset = await page.request.patch('/api/v1/auth/preferences/language', {
        headers: { ...headers, 'X-XSRF-TOKEN': decodeURIComponent(csrf.value) },
        data: { preferred_locale: 'en' },
    });
    expect(reset.status()).toBe(204);
});

test('shows flags and native language names in the header and footer menus', async ({ page }) => {
    const countries = { en: 'gb', lt: 'lt', lv: 'lv', et: 'ee', ru: 'ru', pl: 'pl', uk: 'ua', de: 'de', fr: 'fr', es: 'es', it: 'it', pt: 'pt' };
    await page.setViewportSize({ width: 320, height: 568 });
    await page.goto('/');

    const registry = await page.request.get('/api/v1/public/languages');
    expect(registry.ok()).toBe(true);
    const { data: languages } = await registry.json();

    for (const id of ['interface-language', 'footer-language']) {
        const trigger = page.getByTestId(id);
        await expect(trigger).toContainText('English');
        await expect(trigger.locator('.ui-country-flag')).toHaveAttribute('src', flagAssetPattern('gb'));
        await trigger.press('ArrowDown');
        const menu = page.getByRole('menu');
        await expect(menu.getByRole('menuitemradio')).toHaveCount(supported.length);
        await expect(menu.getByRole('menuitemradio').first()).toBeFocused();
        await expect(menu.getByRole('menuitemradio', { name: 'English' })).toHaveAttribute('aria-checked', 'true');
        for (const { code, native_name, name } of languages) {
            const option = menu.getByRole('menuitemradio', { name: native_name || name, exact: true });
            await expect(option.getByText(native_name || name, { exact: true })).toHaveAttribute('lang', code);
            const flag = option.locator('.ui-country-flag');
            await expect(flag).toHaveAttribute('src', flagAssetPattern(countries[code]));
            await expect.poll(() => flag.evaluate((image) => image.naturalWidth)).toBeGreaterThan(0);
        }
        await menu.press('End');
        await expect(menu.getByRole('menuitemradio').last()).toBeFocused();
        await menu.press('Home');
        await expect(menu.getByRole('menuitemradio').first()).toBeFocused();
        await expect.poll(async () => {
            const box = await menu.boundingBox();
            return !!box && box.x >= 0 && box.x + box.width <= 320 && box.y >= 0 && box.y + box.height <= 568;
        }).toBe(true);
        await page.keyboard.press('Escape');
        await expect(trigger).toBeFocused();
        await expect(menu).toBeHidden();
    }

    const trigger = page.getByTestId('interface-language');
    await trigger.press('ArrowDown');
    await page.keyboard.press('l');
    await expect(page.getByRole('menuitemradio', { name: 'Lietuvių' })).toBeFocused();
    await page.keyboard.press('Enter');
    await expect(page.locator('html')).toHaveAttribute('lang', 'lt');
    await expect(trigger).toContainText('Lietuvių');
    await expect(trigger).toBeFocused();
    await expect(page.getByTestId('footer-language')).toContainText('Lietuvių');
});

test('loads all registered languages and changes the public pages without navigating', { tag: '@public-locale-sweep' }, async ({ page }) => {
    await page.goto('/');
    const menu = await openInterfaceLanguages(selector(page));
    await expect(menu.getByRole('menuitemradio')).toHaveCount(supported.length);
    for (const locale of supported) {
        await chooseLanguage(page, locale);
        await expect(page.getByRole('heading', { name: dictionary(locale)['home.title'], exact: true })).toBeVisible();
        await expect(page).toHaveURL('/');
    }

    const request = page.waitForRequest((request) => new URL(request.url()).pathname === '/api/jobs');
    await page.goto('/jobs');
    expect((await request).headers()['accept-language']).toBe('pt');
    await expect(page.getByRole('heading', { name: dictionary('pt')['jobs.search.title'] })).toBeVisible();
    await expect(selector(page)).toHaveAttribute('data-locale', 'pt');
});

test('registration and error pages share the global switcher on mobile', async ({ page }) => {
    await page.setViewportSize({ width: 390, height: 844 });
    await page.goto('/register/candidate');
    await page.getByLabel('First name').fill('Marija');
    await chooseLanguage(page, 'lt');
    const lt = dictionary('lt');
    await expect(page.getByRole('heading', { name: lt['auth.candidateTitle'] })).toBeVisible();
    await expect(page.getByLabel(lt['common.firstName'])).toHaveValue('Marija');

    await page.goto('/missing-page-for-locale-test');
    await expect(page.getByRole('heading', { name: lt['errors.notFound.title'] })).toBeVisible();
    await chooseLanguage(page, 'et');
    await expect(page.getByRole('heading', { name: dictionary('et')['errors.notFound.title'] })).toBeVisible();
    await expect(selector(page)).toHaveAccessibleName(`${dictionary('et')['navigation.language.label']} Eesti`);
});

test('translates vacancy filter options and preserves the selected category', async ({ page }) => {
    await page.goto('/jobs');
    await chooseLanguage(page, 'en');
    const dialog = await openJobPicker(page, page.locator('#category'));
    await dialog.getByRole('searchbox').fill('Engineering, design and automation');
    const category = dialog.getByRole('checkbox', { name: 'Engineering, design and automation', exact: true });
    const chosen = await category.getAttribute('data-occupation-id');
    await category.check();
    await applyJobPicker(dialog);
    await expect.poll(() => pageAddress(page.url()).searchParams.getAll('category_ids[]')).toEqual([chosen]);
    await chooseLanguage(page, 'lt');

    const filters = page.getByRole('form', { name: 'Paieškos filtrai' });
    const localizedCategory = filters.locator('#category');
    await expect(localizedCategory).toHaveAttribute('value', chosen);
    await expect(localizedCategory).toContainText('Inžinerija, projektavimas ir automatizavimas');
    await expect(filters.getByLabel('Darbo rūšis', { exact: true }).locator('option').first()).toHaveText('Visi tipai');
    await expect(filters.getByLabel('Darbo rūšis', { exact: true }).locator('option').filter({ hasText: /^Visas etatas$/ })).toHaveCount(1);
    await expect(filters.getByLabel('Darbo formatas', { exact: true }).locator('option').first()).toHaveText('Visi darbo formatai');
    await expect(filters.getByLabel('Darbo formatas', { exact: true }).locator('option[value="remote"]')).toHaveText('Nuotolinis darbas');
    await filters.getByRole('button', { name: 'Išvalyti lauką', exact: true }).click();
    await expect(localizedCategory).toHaveAttribute('value', '');
    await expect.poll(() => pageAddress(page.url()).searchParams.getAll('category_ids[]')).toEqual([]);
});

test('shows a local country flag and clears the location by keyboard on mobile', async ({ page }) => {
    await page.setViewportSize({ width: 390, height: 844 });
    await page.goto('/');
    await chooseLanguage(page, 'lt');

    const form = page.getByRole('form', { name: 'Darbo paieška' });
    const location = form.getByRole('combobox', { name: dictionary('lt')['geography.location'] });
    await location.fill('Lithuania');
    const country = form.getByRole('option', { name: /^(Lietuva|Lithuania)$/ });
    await expect(country.locator('img')).toHaveAttribute('src', flagAssetPattern('lt'));
    await country.click();
    const clear = form.getByRole('button', { name: dictionary('lt')['components.combobox.clear'], exact: true });
    const field = location.locator('..');
    const flag = field.locator('img');
    await expect(flag).toHaveAttribute('alt', '');
    await expect.poll(() => flag.evaluate((img) => img.naturalWidth)).toBeGreaterThan(0);
    const [inputBox, clearBox] = await Promise.all([location.boundingBox(), clear.boundingBox()]);
    expect(clearBox.x).toBeGreaterThanOrEqual(inputBox.x + inputBox.width);
    await location.press('Tab');
    await expect(clear).toBeFocused();
    await clear.press('Enter');
    await expect(location).toHaveValue('');
    await expect(location).toBeFocused();
    await expect(clear).toHaveCount(0);
});

test('translates company and vacancy editing without clearing the form', async ({ page }) => {
    await signIn(page, 'employer', '/employer/company');
    const companyName = 'Company name before changing language';
    await page.getByRole('textbox', { name: dictionary('en')['auth.companyName'], exact: true }).fill(companyName);

    await chooseLanguage(page, 'lt');
    const lt = dictionary('lt');
    await expect(page.getByRole('textbox', { name: lt['auth.companyName'], exact: true })).toHaveValue(companyName);
    await expect(page.getByLabel(lt['company.editor.field.legal_name'], { exact: true })).toBeVisible();
    await expect(page.getByRole('textbox', { name: lt['company.editor.field.description'], exact: true })).toBeVisible();
    await expect(page.getByRole('button', { name: lt['employer.ui.save-company-profile'], exact: true })).toBeVisible();

    await page.goto('/employer/jobs/new');
    await expect(page.getByRole('heading', { name: lt['common.ui.create-vacancy'], exact: true })).toBeVisible();
    await expect(page.getByRole('button', { name: lt['common.ui.vacancy-details'], exact: true })).toBeVisible();
    await page.getByRole('button', { name: lt['jobForm.ui.continue'], exact: true }).click();
    await page.getByRole('button', { name: lt['jobs.editor.validation.title'], exact: true }).click();
    await expect(page.locator('#job-form-title')).toBeFocused();
    expect(new URL(page.url()).hash).toBe('');
});

for (const [account, path, locale, area, name] of [
    ['seeker', '/candidate', 'pl', 'candidate', 'Polski'],
    ['employer', '/employer', 'de', 'employer', 'Deutsch'],
    ['admin', '/admin', 'fr', 'admin', 'Français'],
]) {
    test(`switches the language inside the ${area} cabinet`, async ({ page }) => {
        await page.setViewportSize({ width: 390, height: 844 });
        await signIn(page, account, path);
        await chooseLanguage(page, locale);
        await expect(selector(page)).toHaveAccessibleName(`${dictionary(locale)['navigation.language.label']} ${name}`);
        await expect(page).toHaveURL(new RegExp(`/${area}(?:/|$)`));
        if (area === 'candidate') {
            const greeting = dictionary(locale)['dashboard.candidate.welcome'].split('{name}')[0].trim();
            await expect(page.getByRole('heading', { name: new RegExp(`^${greeting}`) })).toBeVisible();
            await expect(page.getByText('Pracodawcy, którzy wyświetlili Twój profil', { exact: true })).toBeVisible();
            await expect(page.getByRole('link', { name: 'Wyświetl nowe oferty', exact: true })).toBeVisible();
        } else {
            await expect(page.getByRole('heading', { name: dictionary(locale)[`dashboard.${area}.title`] })).toBeVisible();
            if (area === 'employer') {
                await expect(page.getByText('Aktive Stellen', { exact: true })).toBeVisible();
            } else {
                await expect(page.getByRole('heading', { name: 'Comptes', exact: true })).toBeVisible();
                await expect(page.getByRole('link', { name: 'Offres actives', exact: true })).toBeVisible();
            }
        }
        const layout = await page.evaluate(() => ({
            document: document.documentElement.scrollWidth,
            viewport: document.documentElement.clientWidth,
            overflow: [...document.querySelectorAll('header *, main *')]
                .filter((element) => element.getBoundingClientRect().right > document.documentElement.clientWidth + 1)
                .map((element) => element.getAttribute('data-test') ?? element.tagName)
                .slice(0, 8),
        }));
        expect(layout.document, `Overflow in ${area}: ${JSON.stringify(layout)}`).toBeLessThanOrEqual(layout.viewport);
        await page.evaluate(() => localStorage.removeItem('jobboard-locale'));
        await page.reload();
        await expect(selector(page)).toHaveAttribute('data-locale', locale);
        await expect(page.locator('html')).toHaveAttribute('lang', locale);
    });
}

test('negotiates a new RTL language without bundling it and fetches only the login dictionaries', async ({ page, browser, baseURL }) => {
    await signIn(page, 'admin', '/admin');
    const { value: csrf } = (await page.context().cookies()).find(({ name }) => name === 'XSRF-TOKEN');
    const headers = { ...sessionHeaders(page), 'X-XSRF-TOKEN': decodeURIComponent(csrf) };
    const language = await page.request.put('/api/v1/admin/languages/ar', {
        headers, data: { name: 'العربية', active: true },
    });
    expect(language.ok(), await language.text()).toBe(true);
    const imported = await page.request.put('/api/v1/admin/translations/ar', {
        headers, data: { entries: { 'auth.signInTitle': 'تسجيل الدخول إلى Portal Fixture' } },
    });
    expect(imported.ok(), await imported.text()).toBe(true);

    const context = await browser.newContext({ baseURL, locale: 'ar' });
    try {
        const visitor = await context.newPage();
        const translation = visitor.waitForResponse((response) =>
            new URL(response.url()).pathname === '/api/v1/public/translations/ar');
        await visitor.goto('/login');
        const response = await translation;
        const { data } = await response.json();
        expect(data.groups).toContain('auth');
        expect(data.groups).not.toContain('admin');
        expect(data.entries['admin.ui.managed-languages']).toBeUndefined();
        await expect(visitor.locator('html')).toHaveAttribute('lang', 'ar');
        await expect(visitor.locator('html')).toHaveAttribute('dir', 'rtl');
        const heading = visitor.getByRole('heading', { name: 'تسجيل الدخول إلى Portal Fixture' });
        await expect(heading).toBeVisible();
        await visitor.evaluate(() => document.fonts.ready);
        const session = await context.newCDPSession(visitor);
        try {
            await session.send('DOM.enable');
            await session.send('CSS.enable');
            const { root } = await session.send('DOM.getDocument');
            const { nodeId } = await session.send('DOM.querySelector', { nodeId: root.nodeId, selector: 'main h1' });
            const { fonts } = await session.send('CSS.getPlatformFontsForNode', { nodeId });
            expect(fonts).toEqual(expect.arrayContaining([
                expect.objectContaining({ familyName: expect.stringMatching(/^Inter/), isCustomFont: true }),
                expect.objectContaining({ glyphCount: expect.any(Number) }),
            ]));
        } finally {
            await session.detach();
        }
        const downloads = await visitor.evaluate(() => performance.getEntriesByType('resource')
            .map(({ name }) => new URL(name)).filter(({ pathname }) => pathname.endsWith('.woff2'))
            .map(({ origin, pathname }) => [origin === location.origin, pathname]));
        expect(downloads).toContainEqual([true, expect.stringMatching(/\/inter-latin-wght-normal-[\w-]+\.woff2$/u)]);
        expect(downloads.every(([local]) => local)).toBe(true);
        await chooseLanguage(visitor, 'en');
        await expect(visitor.locator('html')).toHaveAttribute('dir', 'ltr');
    } finally {
        await context.close();
    }
});
