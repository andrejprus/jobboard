import { expect, test } from '@playwright/test';
import { chooseCountry } from './helpers';
import { pageAddress } from './page-address';

const title = 'Platform Engineer E2E';
const search = (page) => page.locator('#search');
const sidebar = (page) => page.getByRole('complementary', { name: 'Search filters', exact: true });
const card = (page) => page.getByTestId('job-card').getByRole('link', { name: title, exact: true });
const parameters = (page) => pageAddress(page.url()).searchParams;
const isResults = (response) => new URL(response.url()).pathname === '/api/jobs';

test.use({ viewport: { width: 1440, height: 900 } });

test('a failed currency lookup can be retried without losing the salary draft', async ({ page }) => {
    const path = '/api/v1/public/references/currencies';
    await page.route(url => url.pathname === path, route => route.fulfill({ status: 429, json: {} }), { times: 1 });
    await page.goto('/jobs?lang=en');
    const rail = sidebar(page);
    await rail.getByRole('button', { name: 'Salary', exact: true }).click();
    const field = rail.locator('[data-form-field="salary_currency"]');
    await expect(field.getByRole('alert')).toContainText('Could not load catalog options.');
    await rail.locator('#job-search-salary_min').fill('1400');
    const retry = field.getByRole('button', { name: 'Retry' });
    const request = page.waitForResponse(response => new URL(response.url()).pathname === path);
    await retry.press('Enter');
    expect((await request).ok()).toBe(true);
    await expect(field.getByRole('alert')).toHaveCount(0);
    await expect(field.getByRole('combobox')).toHaveValue('EUR');
    await expect(rail.locator('#job-search-salary_min')).toHaveValue('1400');
    const results = page.waitForResponse(isResults);
    await rail.getByRole('button', { name: 'Apply filters', exact: true }).click();
    expect((await results).ok()).toBe(true);
    expect(parameters(page).get('salary_currency')).toBe('EUR');
    expect(parameters(page).get('salary_min')).toBe('1400');
});

test('one application preserves the branch, city and pay in history and on reload', async ({ page }) => {
    await page.goto('/jobs?lang=en');
    await search(page).fill(title);
    await search(page).press('Enter');
    await expect(card(page)).toBeVisible();
    await expect.poll(() => parameters(page).get('q')).toBe(title);
    const rail = sidebar(page);
    await rail.getByTestId('occupation-filter-open').click();
    const dialog = page.getByRole('dialog');
    await dialog.getByRole('searchbox').fill('Platform infrastructure');
    const branch = dialog.getByRole('checkbox', { name: 'Platform infrastructure', exact: true });
    await branch.check();
    const branchId = await branch.getAttribute('data-occupation-id');
    await dialog.getByTestId('occupation-filter-apply').click();
    await expect.poll(() => parameters(page).getAll('subcategory_ids[]')).toEqual([branchId]);
    await expect(card(page)).toBeVisible();

    await rail.getByRole('button', { name: 'Location', exact: true }).click();
    await chooseCountry(page, 'Country', 'Lithuania');
    await chooseCountry(page, 'Region', 'Vilnius County');
    await chooseCountry(page, 'City', 'Vilnius');
    await rail.getByRole('button', { name: 'Salary', exact: true }).click();
    const minimum = rail.locator('#job-search-salary_min');
    await minimum.fill('1700,50');
    await expect(rail.locator('#job-search-currency')).toHaveValue('EUR');
    const queries = [];
    page.on('request', (request) => {
        if (isResults(request)) queries.push(new URL(request.url()).searchParams);
    });
    const applied = page.waitForResponse(isResults);
    await rail.getByRole('button', { name: 'Apply filters', exact: true }).click();
    expect((await applied).status()).toBe(200);
    await expect(card(page)).toBeVisible();
    const filtered = page.url();
    const params = parameters(page);
    expect(params.get('region_id')).toMatch(/^\d+$/u);
    expect(params.get('city_id')).toMatch(/^\d+$/u);
    expect(Object.fromEntries(params)).toMatchObject({
        lang: 'en', q: title, 'subcategory_ids[]': branchId, country_code: 'LT',
        salary_currency: 'EUR', salary_period: 'reported', salary_min: '1700.50',
    });
    expect(queries).toHaveLength(1);
    expect(queries[0].get('city_id')).toBe(params.get('city_id'));
    await card(page).click();
    await expect(page).toHaveURL(/\/jobs\/(?!_\/)[^/?#]+(?:\/_\/|$)/u);
    await page.goBack();
    await expect(page).toHaveURL(filtered);
    const verifyForm = async () => {
        await expect(card(page)).toBeVisible();
        await expect(search(page)).toHaveValue(title);
        await expect(minimum).toHaveValue('1700.50');
        await expect(rail.getByRole('combobox', { name: 'City', exact: true })).toHaveValue('Vilnius');
        await expect(rail.getByTestId('occupation-filter-open')).toContainText('Platform infrastructure');
    };
    await verifyForm();
    await page.reload();
    await verifyForm();
    await page.goBack();
    await expect.poll(() => parameters(page).has('salary_min')).toBe(false);
    await expect(minimum).toHaveValue('');
    await expect(rail.getByTestId('occupation-filter-open')).toContainText('Platform infrastructure');
});

test('server validation opens the salary group, focuses the field and allows correction', async ({ page }) => {
    const invalid = page.waitForResponse(isResults);
    await page.goto('/jobs?lang=en&salary_min=1000&salary_max=10&salary_currency=EUR&salary_period=monthly');
    expect((await invalid).status()).toBe(422);
    const rail = sidebar(page);
    const maximum = rail.locator('#job-search-salary_max');
    await expect(maximum).toBeFocused();
    await expect(maximum).toHaveAttribute('aria-invalid', 'true');
    await maximum.fill('5000');
    await expect(maximum).not.toHaveAttribute('aria-invalid', 'true');
    await expect(rail.locator('#job-search-period')).toHaveValue('monthly');
    await expect(rail.locator('#job-search-currency')).toHaveValue('EUR');
    const corrected = page.waitForResponse(isResults);
    await rail.getByRole('button', { name: 'Apply filters', exact: true }).click();
    expect((await corrected).status()).toBe(200);
    await expect(page.locator('.job-search-results [data-state=error]')).toHaveCount(0);
    await expect(card(page)).toBeVisible();
});

test('a rejected mobile submission reopens the drawer and focuses the invalid amount', async ({ page }) => {
    await page.setViewportSize({ width: 390, height: 844 });
    await page.goto('/jobs?lang=en');
    await expect(card(page)).toBeVisible();
    await page.getByRole('button', { name: 'Search filters', exact: true }).click();
    const drawer = page.getByRole('dialog', { name: 'Search filters' });
    await drawer.getByRole('button', { name: 'Salary', exact: true }).click();
    await drawer.locator('#job-search-salary_min').fill('1000');
    const maximum = drawer.locator('#job-search-salary_max');
    await maximum.fill('10');
    await expect(drawer.locator('#job-search-currency')).toHaveValue('EUR');
    const invalid = page.waitForResponse(isResults);
    const apply = drawer.getByRole('button', { name: 'Apply filters', exact: true });
    await apply.click();
    expect((await invalid).status()).toBe(422);
    await expect(maximum).toBeFocused();
    await expect(maximum).toHaveAttribute('aria-invalid', 'true');
    await maximum.fill('5000');
    await expect(drawer.locator('#job-search-currency')).toHaveValue('EUR');
    const corrected = page.waitForResponse(isResults);
    await apply.click();
    expect((await corrected).status()).toBe(200);
    await expect(drawer).toBeHidden();
    await expect(card(page)).toBeVisible();
});
