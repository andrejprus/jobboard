import { readFileSync } from 'node:fs';
import { expect, test } from '@playwright/test';
import { signIn } from './helpers';

const supported = ['en', 'lt', 'lv', 'et', 'ru', 'pl', 'uk', 'de', 'fr', 'es', 'it', 'pt'];
const dictionary = (locale) => JSON.parse(readFileSync(new URL(`../../resources/js/locales/${locale}.json`, import.meta.url), 'utf8'));
const selector = (page) => page.getByTestId('interface-language');

async function chooseLanguage(page, locale) {
    await expect(selector(page)).toBeVisible();
    await selector(page).selectOption(locale);
    await expect(page.locator('html')).toHaveAttribute('lang', locale);
}

test('loads all registered languages and changes the public pages without navigating', async ({ page }) => {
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
        expect(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth)).toBe(true);
        await page.reload();
        await expect(selector(page)).toHaveValue(locale);
        await expect(page.locator('html')).toHaveAttribute('lang', locale);
    });
}
