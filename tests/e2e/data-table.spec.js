import { expect, test } from '@playwright/test';
import { horizontalOverflow, signIn } from './helpers';

test('administrator searches on the server, configures columns and confirms a selected export', async ({ page }) => {
    await page.setViewportSize({ width: 1440, height: 900 });
    await signIn(page, 'admin', '/admin/users');
    const table = page.getByTestId('data-table');
    await expect(table.getByTestId('data-row').first()).toBeVisible();

    await table.getByRole('button', { name: 'Columns', exact: true }).click();
    const move = page.getByRole('button', { name: 'Move Name up', exact: true });
    await move.press('Enter');
    await expect(move).toBeFocused();
    await expect(table.getByRole('columnheader').nth(1)).toHaveText('Name');
    await page.getByRole('checkbox', { name: 'Status', exact: true }).uncheck();
    await expect(table.getByRole('columnheader', { name: 'Status' })).toHaveCount(0);
    await move.press('Escape');
    await page.reload();
    await expect(table.getByRole('columnheader').nth(1)).toHaveText('Name');
    await expect(table.getByRole('columnheader', { name: 'Status' })).toHaveCount(0);

    await page.goto('/admin/candidates');
    await expect(table.getByRole('columnheader', { name: 'Status', exact: true })).toBeVisible();
    await page.goto('/admin/users');

    const search = page.waitForResponse((response) => {
        const url = new URL(response.url());
        return url.pathname === '/api/v1/admin/users' && url.searchParams.get('search') === 'admin@example.com';
    });
    await table.getByRole('searchbox', { name: 'Search', exact: true }).fill('admin@example.com');
    await table.getByRole('combobox', { name: 'Role', exact: true }).selectOption('admin');
    await table.getByRole('button', { name: 'Apply filters', exact: true }).click();
    const searchResponse = await search;
    expect(new URL(searchResponse.url()).searchParams.get('role')).toBe('admin');
    const filtered = await searchResponse.json();
    expect(filtered.data).toHaveLength(1);
    await expect(table.getByTestId('data-row')).toHaveCount(1);
    const sort = page.waitForResponse((response) => {
        const url = new URL(response.url());
        return url.pathname === '/api/v1/admin/users' && url.searchParams.get('sort') === 'name'
            && url.searchParams.get('search') === 'admin@example.com';
    });
    await table.getByRole('button', { name: 'Name', exact: true }).click();
    expect((await sort).ok()).toBe(true);

    await table.getByRole('checkbox', { name: 'Select records on this page' }).check();
    await table.getByRole('button', { name: 'Export selected records', exact: true }).click();
    const dialog = page.getByRole('dialog', { name: 'Export selected records' });
    await expect(dialog.getByText('Records selected: 1', { exact: true })).toBeVisible();
    await expect(dialog.getByRole('button', { name: 'Download catalog' })).toBeDisabled();
    await dialog.getByLabel('Export justification').fill('Selection for an authorized audit');
    const download = page.waitForEvent('download');
    const exported = page.waitForResponse((response) => new URL(response.url()).pathname === '/api/v1/admin/users/export');
    await dialog.getByRole('button', { name: 'Download catalog' }).click();
    const response = await exported;
    expect(response.ok()).toBe(true);
    expect(response.request().postDataJSON().ids).toEqual([filtered.data[0].id]);
    expect((await download).suggestedFilename()).toBe('jobboard-users.csv');

    await page.setViewportSize({ width: 320, height: 740 });
    const results = table.getByRole('list');
    await expect(results).toBeVisible();
    await expect(table.getByRole('table')).toHaveCount(0);
    const mobileSort = page.waitForResponse((response) => {
        const url = new URL(response.url());
        return url.pathname === '/api/v1/admin/users' && url.searchParams.get('sort') === 'name'
            && url.searchParams.get('direction') === 'desc';
    });
    await table.getByRole('combobox', { name: 'Sort by' }).selectOption('name:desc');
    expect((await mobileSort).ok()).toBe(true);
    await results.locator('summary').first().press('Enter');
    await expect(results.getByText('admin@example.com', { exact: true })).toBeVisible();
    expect(await horizontalOverflow(page)).toBe(0);
});
