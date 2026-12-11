import { readFileSync } from 'node:fs';
import AxeBuilder from '@axe-core/playwright';
import { expect, test } from '@playwright/test';
import { horizontalOverflow, selectInterfaceLanguage } from './helpers';

const { locales } = JSON.parse(readFileSync(new URL('../../database/data/system/locales.json', import.meta.url), 'utf8'));
const copy = (locale) => JSON.parse(readFileSync(new URL(`../../database/data/content/public-policies/${locale}.json`, import.meta.url), 'utf8'));
const slugs = ['privacy', 'terms', 'cookies', 'accessibility'];

test('four policies show every direct translation with JavaScript disabled', async ({ browser, baseURL }) => {
    test.setTimeout(60_000);
    const plain = await browser.newContext({ baseURL, javaScriptEnabled: false });
    try {
        const page = await plain.newPage();
        for (const locale of Object.keys(locales)) {
            for (const slug of slugs) {
                const [title, intro, [section]] = copy(locale)[slug];
                const path = `/${slug}?lang=${locale}`;
                await page.goto(path);
                await expect(page.getByRole('heading', { name: title, exact: true })).toBeVisible();
                await expect(page.getByRole('heading', { name: section, exact: true })).toBeVisible();
                await expect(page.getByText(intro, { exact: true })).toBeVisible();
                await expect(page.locator('link[rel=canonical]')).toHaveAttribute('href', new URL(path, baseURL).href);
            }
        }
    } finally {
        await plain.close();
    }
});

for (const slug of slugs) {
    test(`${slug} renders the selected publication in Vue and switches languages`, async ({ page }) => {
        await page.setViewportSize({ width: 320, height: 900 });
        await page.goto(`/${slug}?lang=en`);
        const language = page.getByTestId('interface-language');
        await expect(language).toHaveAttribute('data-locale', 'en');
        const text = page.getByRole('main').locator('article');
        const [title, intro, [section]] = copy('en')[slug];
        await expect(text.getByRole('heading', { name: title, exact: true })).toHaveAttribute('lang', 'en');
        await expect(text.getByText(intro, { exact: true })).toBeVisible();
        await expect(text.getByRole('heading', { name: section, exact: true })).toBeVisible();
        expect(await horizontalOverflow(page)).toBe(0);

        await selectInterfaceLanguage(language, 'lt');
        await expect(page).toHaveURL(new RegExp(`/${slug}\\?lang=lt$`));
        await expect(text.getByRole('heading', { name: copy('lt')[slug][0], exact: true })).toHaveAttribute('lang', 'lt');
        const accessibility = await new AxeBuilder({ page }).include('main')
            .withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa']).analyze();
        expect(accessibility.violations).toEqual([]);
    });
}
