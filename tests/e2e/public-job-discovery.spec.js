import AxeBuilder from '@axe-core/playwright';
import { expect, test } from '@playwright/test';
import { readFile } from 'node:fs/promises';

const widths = [320, 360, 375, 390, 414, 480, 640, 768, 1024, 1280, 1440, 1920, 2560];
const wcag = ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa'];

test('visitors explore the profession tree and search within the selected branch', async ({ page }) => {
    await page.goto('/');
    const currentJob = await page.request.get('/api/v1/public/jobs?q=Platform+Engineer+E2E');
    const { data: [job] } = await currentJob.json();
    await page.getByRole('main').getByRole('link', { name: 'Job categories', exact: true }).click();
    await expect(page.getByRole('heading', { level: 1, name: 'Job categories' })).toBeVisible();

    const category = page.getByRole('main').locator(`a[href="/job-categories/categories/${job.category_id}"]`);
    await category.focus();
    await page.keyboard.press('Enter');
    await page.getByRole('link', { name: /^Platform infrastructure/ }).click();
    await page.getByRole('link', { name: /^Platform Engineer Vacancies/ }).click();
    await expect(page.getByRole('heading', { level: 1, name: 'Platform Engineer' })).toBeVisible();
    await expect(page.getByRole('heading', { level: 3, name: 'Platform Engineer E2E' })).toBeVisible();

    const breadcrumbs = page.getByRole('navigation', { name: 'Vacancy navigation' });
    await expect(breadcrumbs.getByRole('link', { name: 'Platform infrastructure' })).toBeVisible();
    await expect(breadcrumbs.locator('[aria-current=page]')).toHaveText('Platform Engineer');

    for (const width of widths) {
        await page.setViewportSize({ width, height: 900 });
        expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBe(width);
    }
    await page.setViewportSize({ width: 320, height: 800 });
    expect((await new AxeBuilder({ page }).include('main').withTags(wcag).analyze()).violations).toEqual([]);

    await page.getByRole('main').getByRole('link', { name: 'Browse jobs', exact: true }).click();
    await expect(page).toHaveURL(/\/jobs\?/);
    const url = new URL(page.url());
    expect(url.searchParams.get('category_id')).toBe(String(job.category_id));
    expect(url.searchParams.has('subcategory_id')).toBe(true);
    expect(url.searchParams.has('profession_id')).toBe(true);
    await expect(page.getByRole('heading', { name: 'Platform Engineer E2E' })).toBeVisible();
});

test('geography only opens related branches and explicit locale links work on reload', async ({ page }) => {
    await page.setViewportSize({ width: 390, height: 844 });
    await page.goto('/');
    await page.getByRole('main').getByRole('link', { name: 'Jobs by location', exact: true }).click();
    await page.getByRole('link', { name: /^Lithuania Vacancies/ }).click();
    await expect(page.getByRole('heading', { level: 1, name: 'Lithuania' })).toBeVisible();
    await page.getByRole('link', { name: /^Vilnius County Vacancies/ }).click();
    await page.getByRole('link', { name: /^Vilnius Vacancies/ }).click();
    await expect(page.getByRole('heading', { level: 1, name: 'Vilnius' })).toBeVisible();
    await expect(page.getByRole('heading', { name: 'Companies hiring now' })).toBeVisible();
    await expect(page.getByRole('link', { name: /^Tech Corp/ })).toHaveAttribute('href', '/companies/tech-corp');

    const city = new URL(page.url());
    city.searchParams.set('lang', 'lt');
    await page.goto(city.href);
    await expect(page.locator('html')).toHaveAttribute('lang', 'lt');
    await expect(page.locator('link[rel="canonical"]')).toHaveAttribute('href', city.href);
    await expect(page.locator('link[rel="alternate"][hreflang="en"]')).toHaveCount(1);

    await page.getByTestId('interface-language').selectOption('en');
    await expect(page).toHaveURL(/\?lang=en$/);
    await expect(page.locator('html')).toHaveAttribute('lang', 'en');
    await page.reload();
    await expect(page.locator('html')).toHaveAttribute('lang', 'en');
    await page.getByRole('main').getByRole('link', { name: 'Browse jobs', exact: true }).click();
    await expect(page).toHaveURL(/country_code=LT.*region_id=\d+.*city_id=\d+/);
    await expect(page.getByRole('heading', { name: 'Platform Engineer E2E' })).toBeVisible();
});

test('a failed directory request can be retried and an absent record returns 404', async ({ page }) => {
    await page.route('**/api/v1/public/job-discovery/countries?*', (route) => route.abort(), { times: 1 });
    await page.goto('/job-locations');
    await expect(page.getByRole('main').getByRole('alert')).toBeVisible();
    await page.getByRole('button', { name: 'Try again' }).click();
    await expect(page.getByRole('link', { name: /^Lithuania Vacancies/ })).toBeVisible();
    const response = await page.goto('/job-locations/cities/999999999');
    expect(response.status()).toBe(404);
    await expect(page.getByRole('heading', { level: 1, name: 'Page not found' })).toBeVisible();
    await expect(page.locator('meta[name=robots]')).toHaveAttribute('content', 'noindex, follow');
});

test('active locales render the public catalog in their own language on a narrow screen', async ({ page }) => {
    const response = await page.request.get('/api/v1/public/languages');
    expect(response.ok()).toBe(true);
    const { data: languages } = await response.json();
    expect(languages.length).toBeGreaterThanOrEqual(12);
    await page.setViewportSize({ width: 320, height: 900 });
    for (const { code } of languages) {
        const catalog = JSON.parse(await readFile(new URL(`../../resources/js/localization/locales/${code}.json`, import.meta.url), 'utf8'));
        const document = await page.goto(`/job-categories?lang=${code}`);
        expect(document.headers()['content-language']).toBe(code);
        await expect(page.getByRole('heading', { level: 1, name: catalog['jobs.discovery.categories'] })).toBeVisible();
        await expect(page.getByRole('main').locator('a[href^="/job-categories/categories/"]').first()).toBeVisible();
        expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBe(320);
    }
});
