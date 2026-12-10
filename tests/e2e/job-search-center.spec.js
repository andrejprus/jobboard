import { expect, test } from '@playwright/test';
import AxeBuilder from '@axe-core/playwright';
import { checkPublicLocales, signIn, horizontalOverflow } from './helpers';

const fixture = 'Platform Engineer E2E';

test('active locales render public vacancy search at 320 pixels', { tag: '@public-locale-sweep' }, async ({ page }) => {
    await checkPublicLocales(page, `/jobs?q=${encodeURIComponent(fixture)}&work_mode=hybrid`, 'jobs.search.title', async (page, catalog) => {
        await expect(page.getByRole('searchbox', { name: catalog['home.search.keyword'] })).toHaveValue(fixture);
        await expect(page.getByRole('button', { name: catalog['home.search.filters'], exact: true })).toBeVisible();
        await expect(page.getByRole('heading', { name: fixture, exact: true })).toBeVisible();
    });
});

test('desktop search restores URL filters and the quick preview through browser history', async ({ page }) => {
    await page.setViewportSize({ width: 1440, height: 900 });
    await page.goto('/jobs?q=Platform+Engineer+E2E&work_mode=hybrid');
    const card = page.getByRole('heading', { name: fixture, exact: true });
    await expect(card).toBeVisible();
    await expect(page.getByRole('complementary', { name: 'Search filters' })).toBeVisible();
    await expect(page.getByRole('button', { name: 'Search filters', exact: true })).toBeHidden();
    const preview = page.getByRole('button', { name: 'Quick preview ' + fixture });
    await preview.click();
    await expect(page).toHaveURL(/preview=/);
    const panel = page.getByRole('complementary', { name: 'Quick preview' });
    await expect(panel.getByRole('heading', { name: fixture })).toBeVisible();
    await expect(panel.getByText('Hybrid', { exact: true })).toBeVisible();
    await expect(panel.getByText(/EUR.*Monthly · Gross/)).toBeVisible();
    await expect(panel.getByRole('heading', { name: 'Quick preview', exact: true })).toBeFocused();
    const accessibility = await new AxeBuilder({ page }).include('.job-search-center')
        .withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa']).analyze();
    expect(accessibility.violations).toEqual([]);

    await panel.getByRole('button', { name: 'Close', exact: true }).click();
    await expect(preview).toBeFocused();
    const workMode = page.getByRole('button', { name: /^Remove Work format/ });
    await expect(workMode).toHaveText(/Hybrid/);
    await page.getByLabel('Work format', { exact: true }).selectOption('office');
    await expect(workMode).toHaveText(/Hybrid/);
    await expect(page).toHaveURL(/work_mode=hybrid/);
    await workMode.click();
    await expect(page).not.toHaveURL(/work_mode=/);
    await page.goBack();
    await expect(page).toHaveURL(/work_mode=hybrid/);
    await expect(workMode).toBeVisible();
    await page.reload();
    await expect(card).toBeVisible();
    await expect(page.getByRole('searchbox', { name: 'Profession or skill' })).toHaveValue(fixture);
});

test('a narrow screen skips the preview request and can reset an empty search', async ({ page }) => {
    await page.setViewportSize({ width: 320, height: 800 });
    const previewRequests = [];
    page.on('request', (request) => {
        if (/\/api\/v1\/public\/jobs\/[^/?]+$/.test(request.url())) previewRequests.push(request.url());
    });
    await page.goto('/jobs?q=Platform+Engineer+E2E');
    const card = page.getByRole('heading', { name: fixture, exact: true });
    const link = card.getByRole('link');
    await expect(link).toBeVisible();
    const slug = (await link.getAttribute('href')).split('/').at(-1);
    await page.goto('/jobs?q=Platform+Engineer+E2E&preview=' + slug);
    await expect(card).toBeVisible();
    await expect(page.getByRole('complementary', { name: 'Quick preview' })).toHaveCount(0);
    expect(previewRequests).toEqual([]);
    await expect(link).toHaveAttribute('href', '/jobs/' + slug);

    await page.getByRole('searchbox', { name: 'Profession or skill' }).fill('vacancy-with-no-matches-e2e');
    await page.getByRole('button', { name: 'Search', exact: true }).click();
    const empty = page.locator('[data-state=empty]');
    await expect(empty).toContainText('No jobs found matching your criteria.');
    await empty.getByRole('button', { name: 'Clear all', exact: true }).click();
    await expect(page).toHaveURL(/\/jobs$/);
    await expect(page.locator('#job-search-results')).toBeFocused();
    await expect(card).toBeVisible();
    await page.goBack();
    await expect(empty).toBeVisible();
    expect(await horizontalOverflow(page)).toBe(0);
});

test('radius needs city coordinates and salary sorting needs both units', async ({ page }) => {
    const regionResult = await page.request.get('/api/v1/countries/LT/regions');
    expect(regionResult.ok()).toBeTruthy();
    const { data: regions } = await regionResult.json();
    const regionIds = Object.fromEntries(regions.map((region) => [region.code, region.id]));
    const city = async (regionId) => {
        const result = await page.request.get('/api/v1/regions/' + regionId + '/cities');
        expect(result.ok()).toBeTruthy();
        return (await result.json()).data[0].id;
    };
    const siauliai = await city(regionIds['LT-SA']);
    const vilnius = await city(regionIds['LT-VL']);
    const radius = page.getByLabel('Search radius (km)');
    const sort = page.getByLabel('Sort by');

    await page.goto('/jobs?country_code=LT&region_id=' + regionIds['LT-SA'] + '&city_id=' + siauliai);
    await expect(page.getByRole('combobox', { name: 'City', exact: true })).toHaveValue('Šiauliai');
    await expect(radius).toBeDisabled();
    await expect(sort.locator('option[value="salary_asc"]')).toBeDisabled();
    await page.goto('/jobs?country_code=LT&region_id=' + regionIds['LT-VL'] + '&city_id=' + vilnius
        + '&salary_currency=EUR&salary_period=monthly');
    await expect(radius).toBeEnabled();
    await radius.fill('20');
    await page.getByRole('button', { name: 'Apply filters' }).click();
    await expect(page).toHaveURL(/radius_km=20/);
    await expect(page.getByRole('heading', { name: fixture, exact: true })).toBeVisible();
    const request = page.waitForRequest((request) => new URL(request.url()).searchParams.get('sort') === 'salary_asc');
    await sort.selectOption('salary_asc');
    expect(new URL((await request).url()).searchParams.get('salary_currency')).toBe('EUR');
    await page.getByRole('button', { name: /^Remove Country/ }).click();
    await expect(page).not.toHaveURL(/region_id=|city_id=|radius_km=/);
    await page.getByRole('button', { name: /^Remove Pay period/ }).click();
    await expect(page).not.toHaveURL(/salary_period=|sort=salary_asc/);
    await expect(sort.locator('option[value="salary_asc"]')).toBeDisabled();
});

test('invalid search links report their errors and keep the keyword editable', async ({ page }) => {
    const invalidKeyword = 'x'.repeat(151);
    await page.goto('/jobs?q=' + invalidKeyword);
    const search = page.getByRole('searchbox', { name: 'Profession or skill' });
    await expect(page.locator('[data-state=error]')).toBeVisible();
    await expect(search).toHaveValue(invalidKeyword);
    await expect(search).toHaveAttribute('aria-invalid', 'true');
    await search.fill(fixture);
    await page.getByRole('button', { name: 'Search', exact: true }).click();
    await expect(page.getByRole('heading', { name: fixture, exact: true })).toBeVisible();
    await expect(search).not.toHaveAttribute('aria-invalid', 'true');
});

test('mobile candidate opens the filter drawer and restores a saved search', async ({ page }, testInfo) => {
    await page.setViewportSize({ width: 390, height: 850 });
    await signIn(page, 'seeker', '/candidate/jobs?q=Platform+Engineer+E2E');
    await expect(page.getByRole('heading', { name: fixture, exact: true })).toBeVisible();
    await expect(page.getByRole('button', { name: 'Quick preview ' + fixture })).toBeHidden();
    const filterTrigger = page.getByRole('button', { name: 'Search filters', exact: true });
    await filterTrigger.focus();
    await page.keyboard.press('Enter');
    const drawer = page.getByRole('dialog', { name: 'Search filters' });
    await expect(drawer).toBeVisible();
    await expect(drawer.getByRole('button', { name: 'Apply filters', exact: true })).toBeInViewport();
    const accessibility = await new AxeBuilder({ page }).include('dialog[open]')
        .withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa']).analyze();
    expect(accessibility.violations).toEqual([]);
    await drawer.getByLabel('Work format').selectOption('hybrid');
    await drawer.getByRole('button', { name: 'Apply filters', exact: true }).click();
    await expect(drawer).toBeHidden();
    await expect(filterTrigger).toBeFocused();
    await expect(page).toHaveURL(/work_mode=hybrid/);
    await expect(page.getByRole('heading', { name: fixture, exact: true })).toBeVisible();

    await page.getByRole('button', { name: 'Save search', exact: true }).click();
    const saveDialog = page.getByRole('dialog', { name: 'Save search' });
    const savedSearch = `Hybrid platform roles (${testInfo.project.name})`;
    await saveDialog.getByLabel('Name this search').fill(savedSearch);
    const saved = page.waitForResponse((response) =>
        response.url().endsWith('/api/v1/candidate/saved-searches') && response.request().method() === 'POST');
    await saveDialog.getByRole('button', { name: 'Save search', exact: true }).click();
    expect((await saved).status()).toBe(201);
    await expect(page.getByText('Search saved.', { exact: false })).toBeVisible();
    await page.getByRole('status').filter({ hasText: 'Search saved.' }).getByRole('link', { name: 'Saved searches' }).click();
    await page.getByRole('link', { name: savedSearch, exact: true }).click();
    await expect(page).toHaveURL(/\/candidate\/jobs\?.*work_mode=hybrid/);
    await expect(page.getByRole('heading', { name: fixture, exact: true })).toBeVisible();
    expect(await horizontalOverflow(page)).toBe(0);
});
