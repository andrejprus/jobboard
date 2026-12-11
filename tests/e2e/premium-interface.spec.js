import { expect, test } from '@playwright/test';
import { signIn } from './helpers';

test('workspace navigation, column controls and the record drawer support keyboard use', async ({ page }) => {
    await signIn(page, 'admin', '/admin');
    const sidebar = page.getByTestId('admin-sidebar');
    await expect(sidebar).toHaveCSS('width', '260px');
    await page.getByRole('button', { name: 'Collapse sidebar' }).click();
    await expect(sidebar).toHaveCSS('width', '72px');
    await sidebar.getByRole('button', { name: 'Search menu' }).click();
    const search = page.getByRole('dialog', { name: 'Search menu' }).getByRole('combobox');
    await expect(search).toBeFocused();
    await search.fill('Users');
    await search.press('Enter');
    await expect(page).toHaveURL('/admin/users');

    const table = page.getByRole('table', { name: 'Users' });
    await page.getByRole('button', { name: 'Columns', exact: true }).click();
    await page.getByRole('checkbox', { name: 'Email' }).uncheck();
    await expect(table.getByRole('columnheader', { name: 'Email' })).toHaveCount(0);
    await page.getByRole('checkbox', { name: 'Email' }).check();
    await page.keyboard.press('Escape');
    await expect(table.getByRole('columnheader', { name: 'Email' })).toBeVisible();
    await expect(table.locator('thead')).toHaveCSS('position', 'sticky');
    await table.getByRole('button', { name: 'Open', exact: true }).first().click();
    await expect(page.getByRole('dialog')).toBeVisible();
});

test('administrators can publish interface settings which take effect on public pages', async ({ browser, page, baseURL }) => {
    await signIn(page, 'admin', '/admin/settings');
    const density = page.locator('[name="ui_density"]');
    const radius = page.locator('[name="ui_card_radius"]');
    const companies = page.locator('[name="ui_company_navigation"]');
    const sidebar = page.locator('[name="ui_sidebar_default"]');
    const save = page.getByRole('button', { name: 'Save settings', exact: true });
    await density.selectOption('comfortable');
    await radius.selectOption('soft');
    await sidebar.selectOption('collapsed');
    await companies.uncheck();

    const guest = await browser.newPage({ baseURL });
    try {
        await save.click();
        await expect(page.locator('html')).toHaveAttribute('data-ui-density', 'comfortable');
        await page.reload();
        await expect(density).toHaveValue('comfortable');
        await expect(page.getByTestId('admin-sidebar')).toHaveCSS('width', '72px');
        await guest.goto('/');
        await expect(guest.locator('html')).toHaveAttribute('data-ui-card-radius', 'soft');
        for (const landmark of ['banner', 'contentinfo']) {
            await expect(guest.getByRole(landmark).getByRole('link', { name: 'Companies', exact: true })).toHaveCount(0);
        }
        await guest.goto('/companies');
        await expect(guest.getByRole('heading', { level: 1 })).toBeVisible();
    } finally {
        await density.selectOption('compact');
        await radius.selectOption('standard');
        await sidebar.selectOption('expanded');
        await companies.check();
        const response = page.waitForResponse((response) =>
            response.url().endsWith('/api/v1/admin/settings') && response.request().method() === 'PATCH');
        await save.click();
        expect((await response).ok()).toBe(true);
        await guest.close();
    }
});
