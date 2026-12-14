import AxeBuilder from '@axe-core/playwright';
import { expect, test } from '@playwright/test';
import { currentAccount, horizontalOverflow, signIn } from './helpers';
import { publishFixtureVacancy } from './employer-helpers';

test('employer can select a vacancy by keyboard in a custom mobile card and clear it in the table', async ({ browserName, page }) => {
    const title = 'Table selection engineer ' + browserName + ' ' + crypto.randomUUID();
    await page.setViewportSize({ width: 390, height: 844 });
    await signIn(page, 'employer', '/employer/jobs');
    await publishFixtureVacancy(page, title);
    await page.goto('/employer/jobs');
    const main = page.getByRole('main');
    await main.getByRole('combobox', { name: 'Search', exact: true }).fill(title);
    await main.getByRole('button', { name: 'Apply filters', exact: true }).click();
    const card = page.getByTestId('job-management-card').filter({ hasText: title });
    const mobile = card.getByRole('checkbox');
    await expect(mobile).toBeEnabled();
    await mobile.press('Space');
    await expect(mobile).toBeChecked();
    await expect(main.locator('#job-management-bulk')).toBeVisible();
    await page.setViewportSize({ width: 1440, height: 900 });
    const desktop = page.getByTestId('data-row').filter({ hasText: title }).getByRole('checkbox');
    await expect(desktop).toBeChecked();
    await desktop.press('Space');
    await expect(desktop).not.toBeChecked();
    await expect(main.locator('#job-management-bulk')).toHaveCount(0);
});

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
    const columns = page.getByRole('checkbox', { name: 'Show all columns', exact: true });
    const status = page.getByRole('checkbox', { name: 'Status', exact: true });
    await status.uncheck();
    await expect(columns).toBeChecked({ indeterminate: true });
    await columns.press('Space');
    await expect(columns).toBeChecked();
    await expect(status).toBeChecked();
    await status.uncheck();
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
    const adminRole = page.getByRole('tab', { name: /Administrator/ });
    await adminRole.click();
    await expect(adminRole).toHaveAttribute('aria-selected', 'true');
    await expect(table.getByRole('searchbox', { name: 'Search', exact: true })).toBeEnabled();
    await table.getByRole('searchbox', { name: 'Search', exact: true }).fill('admin@example.com');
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

test('administrator saves, restores and resets local table layouts independently of server filters', async ({ page }, testInfo) => {
    await page.setViewportSize({ width: 1440, height: 900 });
    await signIn(page, 'admin', '/admin/users');
    const table = page.getByTestId('data-table');
    await expect(table.getByTestId('data-row').first()).toBeVisible();
    const { id } = await currentAccount(page);
    const storageKey = `jobboard:table:v1:${encodeURIComponent(id)}:admin.catalog.users`;
    await page.evaluate((key) => localStorage.setItem(key, JSON.stringify({
        order: ['name', 'id'], hidden: ['status', 'id'],
    })), storageKey);
    await page.reload();
    await expect(table.getByRole('columnheader').nth(1)).toHaveText('Name');
    await expect(table.getByRole('columnheader', { name: 'ID', exact: true })).toBeVisible();
    await expect(table.getByRole('columnheader', { name: 'Status', exact: true })).toHaveCount(0);

    const adminRole = page.getByRole('tab', { name: /Administrator/ });
    await adminRole.click();
    await expect(adminRole).toHaveAttribute('aria-selected', 'true');
    await expect(table.getByRole('searchbox', { name: 'Search', exact: true })).toBeEnabled();
    await table.getByRole('searchbox', { name: 'Search', exact: true }).fill('admin@example.com');
    await table.getByRole('button', { name: 'Apply filters', exact: true }).click();
    await expect(table.getByTestId('data-row')).toHaveCount(1);
    const rowHeight = () => table.getByTestId('data-row').first().evaluate((element) => element.getBoundingClientRect().height);

    const views = table.getByRole('button', { name: 'Table views' });
    const saved = table.getByRole('combobox', { name: 'Saved view' });
    const density = table.getByRole('combobox', { name: 'Row density' });
    const name = table.getByRole('textbox', { name: 'View name' });
    const save = table.getByRole('button', { name: 'Save view' });
    await views.press('Enter');
    await expect(views).toHaveAttribute('aria-expanded', 'true');
    await expect(density).toHaveValue('comfortable');
    const comfortableHeight = await rowHeight();
    await density.selectOption('compact');
    await expect(table).toHaveAttribute('data-density', 'compact');
    await expect.poll(rowHeight).toBeLessThan(comfortableHeight);
    await name.fill('audit@example.com');
    await save.click();
    await expect(name).toHaveAttribute('aria-invalid', 'true');
    await expect(name).toHaveAccessibleDescription(/Enter a short name/);
    await name.fill('Shortlist');
    await name.press('Enter');
    await expect(table.getByText('View saved.', { exact: true })).toBeVisible();
    await expect(saved).toHaveValue('Shortlist');
    expect(await page.evaluate((key) => JSON.parse(localStorage.getItem(key)), storageKey)).toEqual({
        order: ['name', 'id'], hidden: ['status'], density: 'compact', active: 'Shortlist',
        views: [{ name: 'Shortlist', order: ['name', 'id'], hidden: ['status'], density: 'compact' }],
    });

    await table.getByRole('button', { name: 'Reset layout' }).click();
    await expect(table.getByText('Default layout restored.', { exact: true })).toBeVisible();
    await expect(table.getByRole('columnheader', { name: 'Status', exact: true })).toBeVisible();
    await expect(table.getByRole('searchbox', { name: 'Search', exact: true })).toHaveValue('admin@example.com');
    await expect(adminRole).toHaveAttribute('aria-selected', 'true');
    await expect(saved.locator('option[value="Shortlist"]')).toHaveCount(1);
    await expect(saved).toHaveValue('');
    await density.selectOption('spacious');
    await expect.poll(rowHeight).toBeGreaterThan(comfortableHeight);
    await name.fill('shortlist');
    await expect(name).toHaveAccessibleDescription(/A view already uses that name/);
    await expect(name).toHaveAttribute('aria-invalid', 'true');
    await name.fill('Review');
    await expect(name).not.toHaveAttribute('aria-invalid', 'true');
    await save.click();
    await expect(saved).toHaveValue('Review');
    await page.screenshot({ path: testInfo.outputPath('table-views-desktop.png'), fullPage: true });

    await page.reload();
    await expect(table).toHaveAttribute('data-density', 'spacious');
    await views.click();
    await expect(saved).toHaveValue('Review');
    await saved.selectOption('Shortlist');
    await expect(table.getByRole('columnheader').nth(1)).toHaveText('Name');
    await expect(table.getByRole('columnheader', { name: 'Status', exact: true })).toHaveCount(0);
    await expect(density).toHaveValue('compact');

    await page.goto('/admin/candidates');
    await expect(table.getByRole('columnheader', { name: 'Status', exact: true })).toBeVisible();
    await views.click();
    await expect(saved.locator('option[value="Review"]')).toHaveCount(0);
    await page.goto('/admin/users');
    await page.setViewportSize({ width: 320, height: 740 });
    const cards = table.getByRole('list');
    await expect(cards).toBeVisible();
    await views.press('Enter');
    await expect(saved).toHaveValue('Shortlist');
    await saved.selectOption('Review');
    await expect(table).toHaveAttribute('data-density', 'spacious');
    await expect.poll(() => horizontalOverflow(page)).toBe(0);
    await page.screenshot({ path: testInfo.outputPath('table-views-mobile.png'), fullPage: true });
    await table.getByRole('button', { name: 'Remove view' }).click();
    await expect(saved).toBeFocused();
    await expect(saved.locator('option[value="Review"]')).toHaveCount(0);
    await expect(table.getByText('View removed.', { exact: true })).toBeVisible();
    await expect(saved.locator('option[value="Shortlist"]')).toHaveCount(1);
    await page.keyboard.press('Escape');
    await expect(views).toBeFocused();
});

test('a saved table view preserves the pinned column and width presets', async ({ page }, testInfo) => {
    await page.setViewportSize({ width: 768, height: 900 });
    await signIn(page, 'admin', '/admin/users');
    const table = page.getByTestId('data-table');
    const viewport = table.locator('.ui-table-scroll');
    const email = table.getByRole('columnheader', { name: 'Email', exact: true });
    const columns = table.getByRole('button', { name: 'Columns', exact: true });
    const column = table.getByRole('combobox', { name: 'Column to adjust' });
    const width = table.getByRole('combobox', { name: 'Column width' });
    const pin = table.getByRole('checkbox', { name: 'Pin this column' });
    await expect(email).toBeVisible();
    const before = await email.evaluate((header) => header.getBoundingClientRect().width);
    await columns.press('Enter');
    await column.selectOption('email');
    await width.selectOption('wide');
    await pin.press('Space');
    await expect(pin).toBeChecked();
    await expect(email).toHaveAttribute('data-column-width', 'wide');
    await expect(email).toHaveAttribute('data-pinned', 'true');
    await expect(table.getByRole('columnheader').nth(1)).toHaveText('Email');
    await expect(table.getByTestId('data-row').first().getByRole('cell').nth(1)).toContainText('@');
    await expect.poll(() => email.evaluate((header) => header.getBoundingClientRect().width)).toBeGreaterThan(before);
    await column.selectOption('name');
    await width.selectOption('wide');
    await column.selectOption('status');
    await width.selectOption('wide');
    await page.keyboard.press('Escape');

    await expect.poll(() => viewport.evaluate((el) => el.scrollWidth - el.clientWidth)).toBeGreaterThan(50);
    const position = await email.evaluate((header) => header.getBoundingClientRect().left);
    await viewport.evaluate((el) => { el.scrollLeft = el.scrollWidth; });
    await expect.poll(() => email.evaluate((header) => header.getBoundingClientRect().left)).toBeCloseTo(position, 0);
    await expect.poll(() => horizontalOverflow(page)).toBe(0);
    await page.screenshot({ path: testInfo.outputPath('table-pinned-column.png') });

    const views = table.getByRole('button', { name: 'Table views' });
    await views.press('Enter');
    const saved = table.getByRole('combobox', { name: 'Saved view' });
    await table.getByRole('textbox', { name: 'View name' }).fill('Wide contacts');
    await table.getByRole('button', { name: 'Save view', exact: true }).click();
    await expect(saved).toHaveValue('Wide contacts');
    await page.reload();
    await expect(email).toHaveAttribute('data-column-width', 'wide');
    await expect(email).toHaveAttribute('data-pinned', 'true');
    await views.press('Enter');
    await table.getByRole('button', { name: 'Reset layout' }).click();
    await expect(email).not.toHaveAttribute('data-pinned', 'true');
    await expect(email).not.toHaveAttribute('data-column-width', 'wide');
    await saved.selectOption('Wide contacts');
    await expect(email).toHaveAttribute('data-pinned', 'true');
    await expect(email).toHaveAttribute('data-column-width', 'wide');
    await page.keyboard.press('Escape');
    await columns.press('Enter');
    await table.getByRole('checkbox', { name: 'Email', exact: true }).uncheck();
    await expect(email).toHaveCount(0);
    await table.getByRole('checkbox', { name: 'Email', exact: true }).check();
    await expect(email).not.toHaveAttribute('data-pinned', 'true');
});

test('table view controls expose labels and fit at 320 pixels', async ({ page, browserName }) => {
    await page.setViewportSize({ width: 320, height: 740 });
    await signIn(page, 'admin', '/admin/users');
    const table = page.getByTestId('data-table');
    await expect(table.getByRole('list')).toBeVisible();
    const withinWidth = async (popup) => {
        const bounds = await popup.boundingBox();
        return bounds && bounds.x >= 0 && bounds.x + bounds.width <= 320;
    };
    const columns = table.getByRole('button', { name: 'Columns', exact: true });
    await columns.press('Enter');
    const columnPopup = table.locator('.ui-popover').filter({ has: page.getByRole('checkbox', { name: 'Status', exact: true }) });
    await expect.poll(() => withinWidth(columnPopup)).toBe(true);
    await columns.press('Escape');
    await table.getByRole('button', { name: 'Table views' }).press('Enter');
    await expect(table.getByRole('combobox', { name: 'Saved view' })).toBeVisible();
    await expect(table.getByRole('combobox', { name: 'Row density' })).toBeVisible();
    await expect(table.getByRole('textbox', { name: 'View name' })).toBeVisible();
    const popover = table.locator('.ui-popover').filter({ has: page.getByRole('textbox', { name: 'View name' }) });
    await expect.poll(() => withinWidth(popover)).toBe(true);
    await expect.poll(() => horizontalOverflow(page)).toBe(0);
    const axe = new AxeBuilder({ page }).include('.ui-table-views').withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa']);
    if (browserName === 'firefox') axe.setLegacyMode();
    const audit = await axe.analyze();
    expect(audit.violations).toEqual([]);
});
