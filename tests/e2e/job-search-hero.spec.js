import { expect, test } from '@playwright/test';
import { horizontalOverflow } from './helpers';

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
    await hero.getByRole('searchbox').fill(title);
    await salary.press('Enter');
    await expect(salary).toHaveAttribute('aria-pressed', 'true');
    await expect(card).toBeVisible();
    expect(Object.fromEntries(new URL(page.url()).searchParams)).toEqual({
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
    expect(Object.fromEntries(new URL(page.url()).searchParams)).toEqual({ lang: 'lt', work_mode: 'hybrid', q: title });
});

test('narrow search and tablet layouts respect disabled salary controls', async ({ page }) => {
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
        await expect(hero.getByRole('searchbox')).toBeVisible();
        await expect(hero.getByRole('button', { name: 'Стажировки', exact: true })).toBeVisible();
        expect(await horizontalOverflow(page)).toBe(0);
    }
});
