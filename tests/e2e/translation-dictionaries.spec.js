import AxeBuilder from '@axe-core/playwright';
import { expect, test } from '@playwright/test';
import { sessionHeaders, signIn, horizontalOverflow } from './helpers';

const workspace = '/admin/translation-dictionaries';
const api = '/api/v1';

async function createReference(page, kind, input) {
    const token = (await page.context().cookies()).find(({ name }) => name === 'XSRF-TOKEN');
    const result = await page.request.post(`${api}/admin/references/${kind}`, { headers: {
        ...sessionHeaders(page), 'X-XSRF-TOKEN': decodeURIComponent(token.value),
    }, data: input });
    expect(result.status(), await result.text()).toBe(201);
    return (await result.json()).data;
}

async function publicReference(page, kind, code) {
    const query = new URLSearchParams({ locale: 'lt', q: code });
    const response = await page.request.get(`${api}/public/references/${kind}?${query}`, { headers: sessionHeaders(page) });
    expect(response.ok(), await response.text()).toBe(true);
    return (await response.json()).data.find((item) => item.code === code);
}

async function findReference(page, kind, code) {
    await expect(page.getByRole('heading', { name: 'Dictionary translations', exact: true })).toBeVisible();
    await page.getByRole('combobox', { name: 'Dictionary', exact: true }).selectOption(kind);
    await page.locator('#dictionary-translation-locale').selectOption('lt');
    await page.getByRole('combobox', { name: 'Search by name or code', exact: true }).fill(code);
    const request = page.waitForRequest((request) => {
        const url = new URL(request.url());
        return url.pathname === `${api}/admin/translation-workspace/dictionaries/${kind}`
            && url.searchParams.get('locale') === 'lt' && url.searchParams.get('q') === code && url.searchParams.get('page') === '1';
    });
    await page.getByRole('button', { name: 'Search', exact: true }).click();
    await request;
}

async function publish(editor, page) {
    await editor.getByTestId('translation-review').click();
    await editor.getByTestId('translation-approve').click();
    await editor.getByTestId('translation-publish').click();
    await page.getByRole('alertdialog').getByRole('button', { name: 'Confirm', exact: true }).click();
}

test('publishes a dictionary name after approval and restores an older revision as draft', async ({ page }) => {
    await signIn(page, 'admin', workspace);
    const systemRequests = [];
    page.on('request', (request) => {
        const path = new URL(request.url()).pathname;
        if (path === `${api}/admin/translation-workspace` || /\/translation-workspace\/(history|drafts|review|approve|publish|restore)$/u.test(path)) {
            systemRequests.push(path);
        }
    });
    const item = await createReference(page, 'categories', { name: 'Greenhouse testing' });
    const first = 'Šiltnamio bandymai';
    const published = 'Šiltnamių tyrimai';
    await findReference(page, 'categories', item.code);
    const field = page.locator('#dictionary-translation-search');
    await field.fill('greenh');
    await expect(page.locator('.form-autocomplete-panel').getByRole('option', { name: item.name, exact: true })).toBeVisible();
    await field.press('ArrowDown');
    await field.press('Enter');
    await expect(field).toHaveValue(item.name);
    await page.getByRole('button', { name: 'Open · Edit Name for Greenhouse testing', exact: true }).click();
    const editor = page.getByRole('dialog', { name: 'Translation editor' });
    const target = editor.getByLabel('Translated text', { exact: true });
    await target.fill(first);
    await editor.getByTestId('translation-save').click();
    await expect(editor.getByText('Draft saved.', { exact: true })).toBeVisible();
    expect(await publicReference(page, 'categories', item.code)).toMatchObject({ id: item.id, name: item.name, code: item.code });

    await target.fill(published);
    await editor.getByTestId('translation-save').click();
    await expect(editor.getByText('Draft saved.', { exact: true })).toBeVisible();
    await publish(editor, page);
    await expect.poll(() => publicReference(page, 'categories', item.code)).toMatchObject({ id: item.id, name: published, code: item.code });

    await editor.getByRole('tab', { name: 'Translation history' }).click();
    const old = editor.getByRole('listitem').filter({ has: page.getByRole('heading', { name: 'Revision 1', exact: true }) });
    await old.getByRole('button', { name: 'Restore as draft', exact: true }).click();
    const restore = page.getByRole('alertdialog', { name: 'Restore as draft' });
    await expect(restore.getByRole('button', { name: 'Cancel' })).toBeFocused();
    await page.keyboard.press('Escape');
    await expect(restore).toHaveCount(0);
    await old.getByRole('button', { name: 'Restore as draft', exact: true }).click();
    await restore.getByRole('button', { name: 'Restore as draft', exact: true }).click();
    await expect(restore).toHaveCount(0);
    await editor.getByRole('tab', { name: 'Edit', exact: true }).click();
    await expect(target).toHaveValue(first);
    expect(await publicReference(page, 'categories', item.code)).toMatchObject({ id: item.id, name: published });
    expect(systemRequests).toEqual([]);
});

test('publishes a nested dictionary description and keeps a safe editor at 320 pixels', async ({ page }) => {
    await page.setViewportSize({ width: 320, height: 900 });
    await signIn(page, 'admin', workspace);
    const parent = await createReference(page, 'categories', { name: 'River research' });
    const child = await createReference(page, 'subcategories', {
        name: 'Freshwater field work', parent_id: parent.registry_id, description: 'Study freshwater habitats.',
    });
    await findReference(page, 'subcategories', child.code);
    const baseline = await publicReference(page, 'subcategories', child.code);
    expect(baseline.parent_id).toBe(parent.registry_id);
    await page.getByRole('list', { name: 'Dictionary translations' }).locator('summary').filter({ hasText: child.name }).click();
    await page.getByRole('button', { name: 'Open · Edit Description for Freshwater field work', exact: true }).click();
    const editor = page.getByRole('dialog', { name: 'Translation editor' });
    const source = editor.getByText('Study freshwater habitats.', { exact: true }).first();
    await expect(source).toHaveAttribute('dir', 'auto');
    await expect(source).not.toHaveAttribute('lang', 'en');
    const target = editor.getByLabel('Translated text', { exact: true });
    const copySource = editor.getByTestId('translation-text-group').getByRole('button', { name: 'Copy source text', exact: true });
    await target.fill('Tarpinis tekstas');
    await copySource.press('Enter');
    await expect(target).toHaveValue(baseline.description);
    await expect(target).toBeFocused();
    await target.fill('<em>Stebėjimai</em>');
    await editor.getByRole('button', { name: 'Preview context', exact: true }).click();
    const preview = editor.getByTestId('translation-preview-surface');
    await expect(preview.getByText('<em>Stebėjimai</em>')).toBeVisible();
    await expect(preview.locator('em')).toHaveCount(0);
    const audit = await new AxeBuilder({ page }).include('[data-test="translation-editor"]')
        .withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa']).analyze();
    expect(audit.violations).toEqual([]);
    expect(await horizontalOverflow(page)).toBe(0);

    const description = 'Gėlavandenių buveinių tyrimai.';
    await target.fill(description);
    await editor.getByTestId('translation-save').click();
    await expect(editor.getByText('Draft saved.', { exact: true })).toBeVisible();
    expect(await publicReference(page, 'subcategories', child.code)).toMatchObject({ description: baseline.description });
    await publish(editor, page);
    await expect.poll(() => publicReference(page, 'subcategories', child.code)).toMatchObject({
        id: baseline.id, code: child.code, name: 'Freshwater field work', parent_id: baseline.parent_id,
        parent_kind: baseline.parent_kind, description,
    });
});
