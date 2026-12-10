import { readFileSync } from 'node:fs';
import { expect, test } from '@playwright/test';
import { sessionHeaders, signIn } from './helpers';

const supported = ['en', 'lt', 'lv', 'et', 'ru', 'pl', 'uk', 'de', 'fr', 'es', 'it', 'pt'];
const dictionary = (locale) => JSON.parse(readFileSync(new URL(`../../resources/js/localization/locales/${locale}.json`, import.meta.url), 'utf8'));
const selector = (page) => page.getByTestId('interface-language');

async function chooseLanguage(page, locale) {
    await expect(selector(page)).toBeVisible();
    await selector(page).selectOption(locale);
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

test('loads all registered languages and changes the public pages without navigating', { tag: '@public-locale-sweep' }, async ({ page }) => {
    await page.goto('/');
    await expect(selector(page).locator('option')).toHaveCount(supported.length);
    for (const locale of supported) {
        await chooseLanguage(page, locale);
        await expect(page.getByRole('heading', { name: dictionary(locale)['home.title'], exact: true })).toBeVisible();
        await expect(page).toHaveURL('/');
    }

    const request = page.waitForRequest((request) => new URL(request.url()).pathname === '/api/jobs');
    await page.goto('/jobs');
    expect((await request).headers()['accept-language']).toBe('pt');
    await expect(page.getByRole('heading', { name: dictionary('pt')['jobs.search.title'] })).toBeVisible();
    await expect(selector(page)).toHaveValue('pt');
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
    await expect(selector(page)).toHaveAccessibleName(dictionary('et')['navigation.language.label']);
});

test('translates vacancy filter options and preserves the selected category', async ({ page }) => {
    await page.goto('/jobs');
    await chooseLanguage(page, 'en');
    const category = page.getByLabel('Category', { exact: true });
    const chosen = await category.selectOption({ label: 'Engineering' });
    await chooseLanguage(page, 'lt');

    const filters = page.getByRole('form', { name: 'Paieškos filtrai' });
    const localizedCategory = filters.getByLabel('Kategorija', { exact: true });
    await expect(localizedCategory).toHaveValue(chosen[0]);
    await expect(localizedCategory.locator('option:checked')).toHaveText('Inžinerija');
    await expect(localizedCategory.locator('option').first()).toHaveText('Visos kategorijos');
    await expect(filters.getByLabel('Darbo rūšis', { exact: true }).locator('option').first()).toHaveText('Visi tipai');
    await expect(filters.getByLabel('Darbo rūšis', { exact: true }).locator('option').filter({ hasText: /^Visas etatas$/ })).toHaveCount(1);
    await expect(filters.getByLabel('Darbo formatas', { exact: true }).locator('option').first()).toHaveText('Visi darbo formatai');
    await expect(filters.getByLabel('Darbo formatas', { exact: true }).locator('option[value="remote"]')).toHaveText('Nuotolinis darbas');
    await expect(filters.getByRole('combobox', { name: 'Subkategorija' })).toHaveAttribute('placeholder', 'Ieškoti');

    await filters.getByRole('button', { name: 'Išvalyti lauką', exact: true }).click();
    await expect(localizedCategory).toHaveValue('');
    await expect(localizedCategory).toBeFocused();
});

test('shows a local country flag and clears the location by keyboard on mobile', async ({ page }) => {
    await page.setViewportSize({ width: 390, height: 844 });
    await page.goto('/');
    await chooseLanguage(page, 'lt');

    const form = page.getByRole('form', { name: 'Darbo paieška' });
    const location = form.getByRole('combobox', { name: dictionary('lt')['geography.location'] });
    await location.fill('Lithuania');
    const country = form.getByRole('option', { name: /^(Lietuva|Lithuania)$/ });
    await expect(country.locator('img')).toHaveAttribute('src', /\/build\/assets\/lt-.*\.svg$/);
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

for (const [account, path, locale, area] of [
    ['seeker', '/candidate', 'pl', 'candidate'],
    ['employer', '/employer', 'de', 'employer'],
    ['admin', '/admin', 'fr', 'admin'],
]) {
    test(`switches the language inside the ${area} cabinet`, async ({ page }) => {
        await page.setViewportSize({ width: 390, height: 844 });
        await signIn(page, account, path);
        await chooseLanguage(page, locale);
        await expect(selector(page)).toHaveAccessibleName(dictionary(locale)['navigation.language.label']);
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
        await expect(selector(page)).toHaveValue(locale);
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
        headers, data: { entries: { 'auth.signInTitle': 'تسجيل الدخول إلى JobBoard' } },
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
        const heading = visitor.getByRole('heading', { name: 'تسجيل الدخول إلى JobBoard' });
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
                expect.objectContaining({ familyName: expect.stringMatching(/^Noto Sans Arabic/), isCustomFont: true }),
            ]));
        } finally {
            await session.detach();
        }
        const arabicFont = await visitor.evaluate(() => performance.getEntriesByType('resource').map(({ name }) => new URL(name))
            .some(({ origin, pathname }) => origin === location.origin && /\/noto-sans-arabic-arabic-[^/]+\.woff2$/.test(pathname)));
        expect(arabicFont).toBe(true);
        await chooseLanguage(visitor, 'en');
        await expect(visitor.locator('html')).toHaveAttribute('dir', 'ltr');
    } finally {
        await context.close();
    }
});
