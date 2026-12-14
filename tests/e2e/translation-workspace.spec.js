import AxeBuilder from '@axe-core/playwright';
import { expect, test } from '@playwright/test';
import { readFile } from 'node:fs/promises';
import { sessionHeaders, signIn, selectInterfaceLanguage, waitForContentArrival } from './helpers';
import { matchesPage } from './page-address';

const workspace = '/admin/translations';
const key = 'common.ui.search';
const locale = 'lt';
const translated = 'Ieškoti darbo vietų';

async function publicText(page) {
    const response = await page.request.get(`/api/v1/public/translations/${locale}?groups%5B%5D=common`, {
        headers: sessionHeaders(page),
    });
    expect(response.ok(), await response.text()).toBe(true);
    return (await response.json()).data.entries[key];
}

test('translation search accepts a key and suggests the visible translated phrase without submitting', async ({ page }) => {
    await signIn(page, 'admin', workspace);
    await page.locator('#translation-language').selectOption(locale);
    const field = page.locator('#translation-search');
    await expect(field).toHaveRole('combobox');
    await field.fill(key);
    await field.press('Enter');
    const edit = page.getByRole('button', { name: `Open translation for ${key}`, exact: true });
    await expect(edit).toBeVisible();
    const phrase = await publicText(page);
    const reads = [];
    page.on('request', request => {
        if (new URL(request.url()).pathname === '/api/v1/admin/translation-workspace') reads.push(request.method());
    });
    await field.fill(phrase.slice(0, 3));
    const choice = page.locator('.form-autocomplete-panel').getByRole('option', { name: phrase, exact: true });
    await expect(choice).toBeVisible();
    await choice.click();
    await expect(field).toHaveValue(phrase);
    await expect(edit).toBeVisible();
    expect(reads).toEqual([]);
});

test('publishes and restores a translation in the open public interface', async ({ page, browser, baseURL }) => {
    test.setTimeout(120_000);
    await signIn(page, 'admin', workspace);
    await expect(page).toHaveURL(workspace);
    const navigation = page.locator('[data-section="localization"]');
    await expect(navigation.getByRole('heading', { name: 'Languages and translations' })).toBeVisible();
    await expect(navigation.getByRole('link', { name: 'Translations', exact: true })).toHaveAttribute('aria-current', 'page');
    await expect(navigation.getByRole('link', { name: 'Reference data', exact: true })).toHaveAttribute('href', '/admin/references');
    await expect(page.getByRole('heading', { name: 'Translation overview' })).toBeVisible();
    await page.locator('#translation-language').selectOption(locale);
    await page.locator('#translation-search').fill(key);
    await page.locator('#translation-search').press('Enter');
    await page.getByRole('button', { name: `Open translation for ${key}`, exact: true }).click();

    const editor = page.getByRole('dialog').filter({ has: page.getByTestId('translation-editor') });
    const target = editor.getByRole('textbox', { name: 'Translated text', exact: true });
    const visitor = await browser.newContext({ baseURL });
    try {
        const jobs = await visitor.newPage();
        await jobs.clock.install();
        await jobs.goto('/jobs');
        await selectInterfaceLanguage(jobs.getByTestId('interface-language'), locale);
        await expect(jobs.locator('html')).toHaveAttribute('lang', locale);
        const search = jobs.getByRole('search');
        const input = search.locator('input[name=q][role=combobox]');
        const original = await publicText(page);
        const query = 'Platform Engineer';
        await expect(search.getByRole('button', { name: original, exact: true })).toBeVisible();
        await input.fill(query);
        await expect(jobs).toHaveURL(matchesPage((url) => url.pathname === '/jobs' && url.searchParams.get('q') === query));
        const url = jobs.url();

        async function expectPublicText(label) {
            await jobs.clock.fastForward(16_000);
            await jobs.evaluate(() => document.dispatchEvent(new Event('visibilitychange')));
            await expect(search.getByRole('button', { name: label, exact: true })).toBeVisible();
            await expect(input).toHaveValue(query);
            await expect(jobs).toHaveURL(url);
        }

        async function publish(next, stillPublished) {
            await editor.getByTestId('translation-review').click();
            await editor.getByTestId('translation-approve').click();
            if (stillPublished) await expectPublicText(stillPublished);
            await editor.getByTestId('translation-publish').click();
            await page.getByRole('alertdialog').getByRole('button', { name: 'Confirm' }).click();
            await expect(editor.getByTestId('translation-publish')).toHaveCount(0);
            await expectPublicText(next);
        }

        const earlier = 'Rasti skelbimų';
        for (const next of [earlier, translated]) {
            await target.fill(next);
            await expect(editor.getByText(next, { exact: true })).toBeVisible();
            await editor.getByTestId('translation-save').click();
            await expect(editor.getByTestId('translation-review')).toBeVisible();
            await publish(next, next === earlier ? original : undefined);
        }

        await editor.getByRole('tab', { name: 'Translation history' }).click();
        await expect(editor.locator('ins').first()).toHaveText(translated);
        const earlierRevision = editor.getByRole('listitem')
            .filter({ has: page.getByText('Published', { exact: true }) })
            .filter({ has: page.locator('ins', { hasText: earlier }) });
        await earlierRevision.getByRole('button', { name: 'Restore as draft' }).click();
        const restore = page.getByRole('alertdialog', { name: 'Restore as draft' });
        await expect(restore.getByRole('button', { name: 'Cancel' })).toBeFocused();
        await page.keyboard.press('Escape');
        await expect(restore).toHaveCount(0);
        await earlierRevision.getByRole('button', { name: 'Restore as draft' }).click();
        await restore.getByRole('button', { name: 'Restore as draft', exact: true }).click();
        await expect(restore).toHaveCount(0);
        await publish(earlier);
        await editor.getByRole('tab', { name: 'Compare languages' }).click();
        const comparison = editor.getByRole('tabpanel', { name: 'Compare languages' });
        await comparison.getByRole('combobox', { name: 'Choose a language' }).selectOption('en');
        await expect(comparison.getByText('Search', { exact: true })).toBeVisible();
    } finally {
        await visitor.close();
    }
});

test('uses a responsive workspace and accessible controls on a narrow screen', async ({ page }) => {
    await page.setViewportSize({ width: 320, height: 900 });
    await signIn(page, 'admin', workspace);
    await expect(page.getByRole('heading', { name: 'Translation overview' })).toBeVisible();
    await expect(page.getByTestId('translation-enums')).toBeVisible();
    await expect(page.getByTestId('page-total')).toBeVisible();
    await waitForContentArrival(page);
    const widths = await page.evaluate(() => ({ document: document.documentElement.scrollWidth, viewport: document.documentElement.clientWidth }));
    expect(widths.document).toBeLessThanOrEqual(widths.viewport);
    const audit = await new AxeBuilder({ page }).include('main')
        .withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa']).analyze();
    expect(audit.violations).toEqual([]);
});

test('loads an Enum branch only when expanded and opens a case for editing', async ({ page }) => {
    await signIn(page, 'admin', workspace);
    await expect(page.getByRole('heading', { name: 'Translation overview' })).toBeVisible();
    const enumPath = '/api/v1/admin/translation-workspace/enums';
    const enumRequests = [];
    page.on('request', (request) => {
        const path = new URL(request.url()).pathname;
        if (path.startsWith(enumPath)) enumRequests.push(path);
    });
    await page.getByRole('button', { name: 'Enum translations', exact: true }).click();
    const tree = page.getByRole('region', { name: 'Enum translations', exact: true });
    await tree.getByRole('button', { name: 'Jobs', exact: true }).click();
    expect(enumRequests).toEqual([enumPath]);
    await tree.getByRole('button', { name: 'JobLifecycle', exact: true }).click();
    const key = 'enums.job_lifecycle.draft.label';
    await expect(tree.getByText(key, { exact: true })).toBeVisible();
    expect(enumRequests).toEqual([enumPath, `${enumPath}/job_lifecycle`]);
    await tree.getByRole('button', { name: `Open translation for ${key}`, exact: true }).click();
    const editor = page.getByTestId('translation-editor');
    await expect(editor.getByText(key, { exact: true })).toBeVisible();
});

test('checks a JSON import and moves imported drafts into review together', async ({ page }) => {
    await signIn(page, 'admin', workspace);
    await expect(page.getByRole('heading', { name: 'Translation overview' })).toBeVisible();
    await page.locator('#translation-language').selectOption(locale);
    await page.getByRole('button', { name: 'Import translations', exact: true }).click();
    const importer = page.getByRole('dialog', { name: 'Import translations' });
    const input = importer.getByRole('textbox', { name: 'Translations (JSON)' });
    await input.fill(JSON.stringify({ 'common.ui.unknown-import-key': 'Nežinomas raktas' }));
    await importer.getByRole('button', { name: 'Check entries' }).click();
    await expect(importer.getByText('Ready to import 0. Errors 1.')).toBeVisible();
    await input.fill(JSON.stringify({ 'common.ui.apply-filters': 'Pritaikyti pasirinktus filtrus', 'common.ui.open': 'Atverti įrašą' }));
    const importDrafts = importer.getByRole('button', { name: 'Import as drafts' });
    await expect(importDrafts).toBeDisabled();
    await importer.getByRole('button', { name: 'Check entries' }).click();
    await expect(importDrafts).toBeEnabled();
    await importDrafts.click();
    await expect(page.getByText('Drafts imported 2.')).toBeVisible();

    await page.locator('#translation-group').selectOption('common');
    await page.locator('#translation-status').selectOption('draft');
    await page.getByRole('checkbox', { name: 'Select translation for common.ui.apply-filters', exact: true }).check();
    await page.getByRole('checkbox', { name: 'Select translation for common.ui.open', exact: true }).check();
    await page.getByRole('region', { name: 'Bulk translation actions' }).getByRole('button', { name: 'Request review' }).click();
    await page.getByRole('alertdialog').getByRole('button', { name: 'Confirm' }).click();
    await expect(page.getByText('Translations updated: 2.')).toBeVisible();
    await page.getByRole('button', { name: 'Review queue', exact: true }).click();
    await expect(page.getByText('Atverti įrašą', { exact: true })).toBeVisible();
});

test('imports a CSV as a draft and exports only published translations', async ({ page }) => {
    await signIn(page, 'admin', workspace);
    await expect(page.getByRole('heading', { name: 'Translation overview' })).toBeVisible();
    await page.locator('#translation-language').selectOption(locale);
    await page.getByRole('button', { name: 'Import translations', exact: true }).click();
    const importDialog = page.getByRole('dialog', { name: 'Import translations' });
    await importDialog.getByRole('combobox', { name: 'File format' }).selectOption('csv');
    const phrase = 'Raskite naujų karjeros galimybių';
    await importDialog.locator('input[type="file"]').setInputFiles({
        name: 'translations-lt.csv', mimeType: 'text/csv',
        buffer: Buffer.from(`source,Target language,Message ID\r\nFind jobs,"${phrase}",navigation.public.jobs\r\n`),
    });
    await importDialog.getByRole('textbox', { name: 'Key column header' }).fill('Message ID');
    await expect(importDialog.getByRole('button', { name: 'Check entries' })).toBeDisabled();
    await importDialog.getByRole('textbox', { name: 'Text column header' }).fill('Target language');
    const preview = page.waitForResponse((response) => new URL(response.url()).pathname.endsWith('/exchange/import'));
    await importDialog.getByRole('button', { name: 'Check entries' }).click();
    expect((await (await preview).json()).data).toMatchObject({ valid: 1, invalid: 0, dry_run: true, imported: 0 });
    await importDialog.getByRole('button', { name: 'Import as drafts' }).click();
    await expect(page.getByText('Drafts imported 1.')).toBeVisible();

    await page.getByRole('button', { name: 'Export published translations', exact: true }).click();
    const exportDialog = page.getByRole('dialog', { name: 'Export published translations' });
    await exportDialog.getByRole('combobox', { name: 'File format' }).selectOption('csv');
    await exportDialog.getByRole('combobox', { name: 'Group' }).selectOption('navigation');
    const ready = page.waitForEvent('download');
    await exportDialog.getByRole('button', { name: 'Download', exact: true }).click();
    const downloaded = await ready;
    expect(downloaded.suggestedFilename()).toBe('translations-lt.csv');
    const csv = await readFile(await downloaded.path(), 'utf8');
    expect(csv).toContain('navigation.public.jobs,');
    expect(csv).not.toContain('common.ui.search,');
    expect(csv).not.toContain(phrase);
});

test('downloads a grouped Excel workbook and validates it as a new import', async ({ page }) => {
    await signIn(page, 'admin', workspace);
    await expect(page.getByRole('heading', { name: 'Translation overview' })).toBeVisible();
    await page.locator('#translation-language').selectOption(locale);
    await page.getByRole('button', { name: 'Export published translations', exact: true }).click();
    const exportDialog = page.getByRole('dialog', { name: 'Export published translations' });
    await exportDialog.getByRole('combobox', { name: 'File format' }).selectOption('xlsx');
    await exportDialog.getByRole('combobox', { name: 'Group' }).selectOption('navigation');
    const ready = page.waitForEvent('download');
    await exportDialog.getByRole('button', { name: 'Download', exact: true }).click();
    const downloaded = await ready;
    const filename = downloaded.suggestedFilename();
    expect(filename).toBe('translations-lt.xlsx');
    const buffer = await readFile(await downloaded.path());
    expect(buffer.subarray(0, 2).toString('ascii')).toBe('PK');

    await page.getByRole('button', { name: 'Import translations', exact: true }).click();
    const importDialog = page.getByRole('dialog', { name: 'Import translations' });
    await importDialog.getByRole('combobox', { name: 'File format' }).selectOption('xlsx');
    await importDialog.locator('input[type="file"]').setInputFiles({
        name: filename, mimeType: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', buffer,
    });
    const preview = page.waitForResponse((response) => new URL(response.url()).pathname.endsWith('/exchange/import'));
    await importDialog.getByRole('button', { name: 'Check entries' }).click();
    const { data } = await (await preview).json();
    expect(data).toMatchObject({ invalid: 0, dry_run: true, imported: 0 });
    expect(data.valid).toBeGreaterThan(0);
});
