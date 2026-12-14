import { expect, test } from '@playwright/test';
import { horizontalOverflow, sessionHeaders, signIn } from './helpers';

const api = '/api/v1/admin/seo';
const button = (parent, name) => parent.getByRole('button', { name, exact: true });
const tab = (page, name) => page.getByRole('tab', { name, exact: true });
const panel = (page, name) => page.getByRole('tabpanel', { name, exact: true });

async function save(editor) {
    await button(editor, 'Save settings').click();
    await expect(editor.getByRole('status')).toContainText('SEO changes saved.');
    await button(editor, 'Close').click();
    await expect(editor).toHaveCount(0);
}

async function applyFilter(page, section, key, value, apply) {
    const response = page.waitForResponse(item => {
        const url = new URL(item.url());
        return url.pathname === `${api}/${section}` && url.searchParams.get(key) === value;
    });
    await apply();
    const result = await response;
    expect(result.ok()).toBe(true);
    return result.json();
}

test('creates, finds, edits and deletes a redirect and protects an unsaved destination', async ({ page }) => {
    await page.setViewportSize({ width: 1440, height: 960 });
    await signIn(page, 'admin', '/admin/seo');
    await tab(page, 'Redirects').click();
    const list = panel(page, 'Redirects');
    const editor = page.getByRole('dialog', { name: 'Redirects' });
    const target = editor.getByRole('textbox', { name: 'Destination path' });
    const path = '/jobs/legacy-workspace';
    await button(list, 'Add entry').click();
    await editor.getByRole('textbox', { name: 'Old path' }).fill(path);
    await target.fill('/jobs');
    await save(editor);

    const search = list.getByRole('combobox', { name: 'Search', exact: true });
    await search.fill('legacy-workspace');
    await expect(page.locator('.form-autocomplete-panel').getByRole('option', { name: path })).toBeVisible();
    await search.press('Escape');
    await expect(search).toHaveValue('legacy-workspace');
    const response = await applyFilter(page, 'redirects', 'q', 'legacy-workspace', () => search.press('Enter'));
    expect(response.data).toMatchObject([{ source_path: path, target_path: '/jobs' }]);
    await button(list, 'Edit').click();
    await expect(target).toHaveValue('/jobs');
    await target.fill('/companies');
    await page.keyboard.press('Escape');
    const discard = page.getByRole('alertdialog', { name: 'Discard unsaved changes' });
    await button(discard, 'Cancel').click();
    await expect(target).toHaveValue('/companies');
    await button(editor, 'Close').click();
    await button(discard, 'Discard unsaved changes').click();
    await expect(editor).toHaveCount(0);
    await button(list, 'Edit').click();
    await expect(target).toHaveValue('/jobs');
    await target.fill('/about');
    await save(editor);
    await expect(list.getByText('/about', { exact: true })).toBeVisible();
    await button(list, 'Edit').click();
    await expect(target).toHaveValue('/about');
    await button(editor, 'Delete').click();
    await button(page.getByRole('alertdialog'), 'Delete').click();
    await expect(editor).toHaveCount(0);
    await expect(list.getByText(path, { exact: true })).toHaveCount(0);
    const readback = await page.request.get(`${api}/redirects?q=legacy-workspace`, { headers: sessionHeaders(page) });
    expect((await readback.json()).data).toEqual([]);
    await button(list, 'Clear filters').click();
    await expect(search).toHaveValue('');

    await tab(page, 'Change history').click();
    const history = panel(page, 'Change history');
    const changes = await applyFilter(page, 'revisions', 'section', 'redirects',
        () => history.getByRole('combobox', { name: 'SEO section' }).selectOption('redirects'));
    expect(changes.data.every(row => row.section === 'redirects')).toBe(true);
    expect(changes.data.filter(row => row.record_id === response.data[0].id).map(row => row.operation))
        .toEqual(['deleted', 'updated', 'created']);
    await history.getByRole('row').filter({ hasText: 'Updated' }).getByRole('button', { name: 'Open' }).first().click();
    const diff = page.getByRole('dialog', { name: 'Change history' });
    await expect(diff.getByText('/jobs', { exact: true })).toBeVisible();
    await expect(diff.getByText('/about', { exact: true })).toBeVisible();
});

test('uses real audit, queue and locale filters with keyboard tabs and a narrow display', async ({ page }, testInfo) => {
    await page.setViewportSize({ width: 360, height: 820 });
    await signIn(page, 'admin', '/admin/seo');
    await expect(panel(page, 'Overview')).toBeVisible();
    await tab(page, 'Overview').press('End');
    await expect(tab(page, 'Indexing queue')).toBeFocused();
    const queue = panel(page, 'Indexing queue');
    await applyFilter(page, 'indexing', 'status', 'failed',
        () => queue.getByRole('combobox', { name: 'Status', exact: true }).selectOption('failed'));
    await applyFilter(page, 'indexing', 'status', null, () => button(queue, 'Clear filters').click());
    await tab(page, 'Audit log').click();
    await applyFilter(page, 'audit', 'check', 'missing_title',
        () => panel(page, 'Audit log').getByRole('combobox', { name: 'Check', exact: true }).selectOption('missing_title'));
    await tab(page, 'Metadata').click();
    await applyFilter(page, 'metadata', 'locale', 'en',
        () => panel(page, 'Metadata').getByRole('combobox', { name: 'Content language' }).selectOption('en'));
    for (const width of [320, 768, 1440]) {
        await page.setViewportSize({ width, height: 900 });
        await expect.poll(() => tab(page, 'Metadata').evaluate(item => item.offsetHeight)).toBeLessThan(80);
        await expect.poll(() => tab(page, 'Metadata').evaluate(item => item.clientWidth >= item.scrollWidth)).toBe(true);
        expect(await horizontalOverflow(page), `SEO filters at ${width}px`).toBe(0);
        await page.screenshot({ path: testInfo.outputPath(`seo-filters-${width}.png`) });
    }
});
