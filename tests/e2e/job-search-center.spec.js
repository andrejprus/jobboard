import { expect, test } from '@playwright/test';
import AxeBuilder from '@axe-core/playwright';
import { signIn } from './helpers';

const fixture = 'Platform Engineer E2E';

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
    const accessibility = await new AxeBuilder({ page }).include('.job-search-center')
        .withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa']).analyze();
    expect(accessibility.violations).toEqual([]);

    await panel.getByRole('button', { name: 'Close', exact: true }).click();
    await expect(preview).toBeFocused();
    const workMode = page.getByRole('button', { name: /^Remove Work format/ });
    await workMode.click();
    await expect(page).not.toHaveURL(/work_mode=/);
    await page.goBack();
    await expect(page).toHaveURL(/work_mode=hybrid/);
    await expect(workMode).toBeVisible();
    await page.reload();
    await expect(card).toBeVisible();
    await expect(page.getByRole('searchbox', { name: 'Profession or skill' })).toHaveValue(fixture);
});

test('mobile candidate opens the filter drawer and restores a saved search', async ({ page }) => {
    await page.setViewportSize({ width: 390, height: 850 });
    await signIn(page, 'seeker', '/candidate/jobs?q=Platform+Engineer+E2E');
    await expect(page.getByRole('heading', { name: fixture, exact: true })).toBeVisible();
    await expect(page.getByRole('button', { name: 'Quick preview ' + fixture })).toBeHidden();
    const filterTrigger = page.getByRole('button', { name: 'Search filters', exact: true });
    await filterTrigger.focus();
    await page.keyboard.press('Enter');
    const drawer = page.getByRole('dialog', { name: 'Search filters' });
    await expect(drawer).toBeVisible();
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
    await saveDialog.getByLabel('Name this search').fill('Hybrid platform roles');
    const saved = page.waitForResponse((response) =>
        response.url().endsWith('/api/v1/candidate/saved-searches') && response.request().method() === 'POST');
    await saveDialog.getByRole('button', { name: 'Save search', exact: true }).click();
    expect((await saved).status()).toBe(201);
    await expect(page.getByText('Search saved.', { exact: false })).toBeVisible();
    await page.getByRole('status').filter({ hasText: 'Search saved.' }).getByRole('link', { name: 'Saved searches' }).click();
    await page.getByRole('link', { name: 'Hybrid platform roles' }).click();
    await expect(page).toHaveURL(/\/candidate\/jobs\?.*work_mode=hybrid/);
    await expect(page.getByRole('heading', { name: fixture, exact: true })).toBeVisible();
    expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBe(390);
});
