import { expect, test } from '@playwright/test';
import { horizontalOverflow } from './helpers';
import { matchesPage, pageAddress } from './page-address';

const title = 'Platform Engineer E2E';

test('quick filters use the search query, keep the selected language and restore results from history', async ({ page }) => {
    await page.setViewportSize({ width: 1440, height: 900 });
    await page.goto('/jobs?lang=lt&work_mode=hybrid');
    const hero = page.locator('.job-search-hero');
    const salary = hero.getByRole('button', { name: 'Su atlyginimu', exact: true });
    const experience = hero.getByRole('button', { name: 'Patirtis nebūtina', exact: true });
    const card = page.getByRole('heading', { name: title, exact: true });
    await expect(hero.getByRole('heading', { level: 1, name: 'Darbo paieška' })).toBeVisible();
    await expect(salary).toHaveAttribute('aria-pressed', 'false');
    await hero.locator('input[name=q]').fill(title);
    await salary.press('Enter');
    await expect(salary).toHaveAttribute('aria-pressed', 'true');
    await expect(card).toBeVisible();
    expect(Object.fromEntries(pageAddress(page.url()).searchParams)).toEqual({
        lang: 'lt', work_mode: 'hybrid', q: title, has_salary: '1',
    });
    const filtered = page.url();
    await experience.press('Space');
    await expect(experience).toHaveAttribute('aria-pressed', 'true');
    await expect(page.getByTestId('state-action')).toBeVisible();
    await expect(card).toHaveCount(0);
    await page.goBack();
    await expect(page).toHaveURL(filtered);
    await expect(card).toBeVisible();
    await page.reload();
    await expect(salary).toHaveAttribute('aria-pressed', 'true');
    await expect(experience).toHaveAttribute('aria-pressed', 'false');
    await salary.click();
    await expect(salary).toHaveAttribute('aria-pressed', 'false');
    await expect(card).toBeVisible();
    expect(Object.fromEntries(pageAddress(page.url()).searchParams)).toEqual({ lang: 'lt', work_mode: 'hybrid', q: title });
});

test('narrow search and tablet layouts respect disabled salary controls', async ({ page }) => {
    // Simulate an older server document and verify the network fallback.
    await page.route('**/jobs?lang=ru&*', async (route) => {
        const response = await route.fetch();
        const body = await response.text();
        expect(body).toContain('id="public-settings"');
        await route.fulfill({ response, body: body.replace('id="public-settings"', 'id="old-settings"') });
    });
    await page.route('**/api/v1/public/settings*', async (route) => {
        const response = await route.fetch();
        const json = await response.json();
        await route.fulfill({ response, json: { ...json, data: { ...json.data, ui_search_salary: false } } });
    });
    await page.setViewportSize({ width: 320, height: 800 });
    await page.goto('/jobs?lang=ru&q=Platform+Engineer+E2E');
    const hero = page.locator('.job-search-hero');
    await expect(hero.getByRole('heading', { name: 'Поиск вакансий' })).toBeVisible();
    await expect(hero.getByRole('button', { name: 'С указанной зарплатой' })).toHaveCount(0);
    await expect(page.getByRole('heading', { name: title, exact: true })).toBeVisible();
    for (const width of [320, 390, 768, 1024, 1440]) {
        await page.setViewportSize({ width, height: 850 });
        await expect(hero.locator('input[name=q]')).toBeVisible();
        await expect(hero.getByRole('button', { name: 'Стажировки', exact: true })).toBeVisible();
        expect(await horizontalOverflow(page)).toBe(0);
    }
});

test('select a city by keyboard, reload and filter by country without losing the job title', async ({ page }) => {
    await page.setViewportSize({ width: 390, height: 844 });
    await page.goto('/jobs?lang=en&q=Platform');
    const hero = page.locator('.job-search-hero');
    const location = hero.getByRole('combobox', { name: 'Location' });
    await expect(page.locator('.job-search-center a:is([href*="/country_code/"], [href*="country_code="]), .job-search-center a:is([href*="/country/"], [href*="country="])')).toHaveCount(0);
    await location.fill('Vilnius');
    const city = page.getByRole('option', { name: /^Vilnius,/u });
    await expect(city).toBeVisible();
    await location.press('ArrowDown');
    if (await location.getAttribute('aria-activedescendant') !== await city.getAttribute('id')) {
        await location.press('ArrowDown');
    }
    await expect(location).toHaveAttribute('aria-activedescendant', await city.getAttribute('id'));
    await location.press('Enter');
    await expect(page).toHaveURL(matchesPage(({ searchParams }) => searchParams.get('country_code') === 'LT'
        && searchParams.has('region_id') && searchParams.has('city_id') && searchParams.get('q') === 'Platform'));
    const selected = page.url();
    await expect(page.getByRole('heading', { name: title, exact: true })).toBeVisible();
    await page.reload();
    await expect(location).toHaveValue(/^Vilnius/u);
    await expect(hero.locator('a:is([href*="/country_code/"], [href*="country_code="])')).toHaveCount(0);
    await expect(hero).not.toContainText('Jobs abroad');
    await location.fill('Lithuania');
    await page.getByRole('option', { name: 'Lithuania', exact: true }).click();
    await expect(location).toHaveValue('Lithuania');
    expect(Object.fromEntries(pageAddress(page.url()).searchParams)).toEqual({ lang: 'en', country_code: 'LT', q: 'Platform' });
    await page.goBack();
    await expect(page).toHaveURL(selected);
    await expect(location).toHaveValue(/^Vilnius/u);
    expect(await horizontalOverflow(page)).toBe(0);
});

test('Escape discards the location draft and an unmatched location can be submitted by keyboard or button', async ({ page }) => {
    await page.setViewportSize({ width: 390, height: 844 });
    await page.goto('/jobs?lang=en&country_code=LT');
    const hero = page.locator('.job-search-hero');
    const location = hero.getByRole('combobox', { name: 'Location' });
    const submit = hero.locator('button[type="submit"]');
    await expect(location).toHaveValue('Lithuania');
    await location.fill('Never applied');
    await location.press('Escape');
    await expect(location).toHaveValue('Lithuania');
    await submit.click();
    await expect(page).toHaveURL(matchesPage(({ searchParams }) => searchParams.get('country_code') === 'LT'));
    await location.fill('West valley');
    await expect(location).toHaveAttribute('aria-expanded', 'true');
    await expect(location).not.toHaveAttribute('aria-busy', 'true');
    await location.press('Enter');
    await expect(page).toHaveURL(matchesPage(({ searchParams }) => searchParams.get('location') === 'West valley' && !searchParams.has('country_code')));
    await expect(location).toHaveValue('West valley');
    await location.fill('Vilnius');
    await expect(page.getByRole('option', { name: /^Vilnius,/u })).toBeVisible();
    await submit.click();
    await expect(page).toHaveURL(matchesPage(({ searchParams }) => searchParams.get('location') === 'Vilnius'));
    await location.fill('South valley');
    await location.press('Tab');
    await expect(location).toHaveValue('South valley');
    await submit.click();
    await expect(page).toHaveURL(matchesPage(({ searchParams }) => searchParams.get('location') === 'South valley'));
    await location.fill('');
    await location.press('Enter');
    await expect(page).toHaveURL(matchesPage(({ searchParams }) => !searchParams.has('location')));
    await expect(location).toHaveValue('');
});

test('one click opens location choices without typing, supports reopening and keeps other filters', async ({ page }) => {
    for (const width of [390, 1440]) {
        await page.setViewportSize({ width, height: 844 });
        await page.goto('/jobs?lang=en&q=Platform');
        const field = page.locator('.job-search-hero .form-combobox');
        const input = field.getByRole('combobox');
        const open = field.locator('button[data-input-action=expand]');
        await open.click();
        await expect(field.getByRole('option').first()).toBeVisible();
        await expect(input).toHaveAttribute('aria-expanded', 'true');
        await expect(input).not.toHaveAttribute('aria-activedescendant', /.+/u);
        await field.locator('button[data-input-action=collapse]').click();
        await expect(input).toHaveAttribute('aria-expanded', 'false');
        await open.click();
        await expect(field.getByRole('option').first()).toBeVisible();
        // Leave the mouse over the toggle so that its tooltip is also visible.
        await input.press('Escape');
        await expect(input).toHaveAttribute('aria-expanded', 'false');
        await expect(field.getByRole('tooltip')).toHaveCount(0);
        await input.press('ArrowDown');
        await expect(input).toHaveAttribute('aria-activedescendant', /.+/u);
        await input.press('Enter');
        await expect(page).toHaveURL(matchesPage(({ searchParams }) => searchParams.has('country_code') && searchParams.get('q') === 'Platform'));
        expect(await horizontalOverflow(page)).toBe(0);
    }
});
