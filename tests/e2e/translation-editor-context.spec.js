import AxeBuilder from '@axe-core/playwright';
import { expect, test } from '@playwright/test';
import { sessionHeaders, signIn, horizontalOverflow } from './helpers';

const workspace = '/admin/translations';
const api = '/api/v1/admin';

async function mutationHeaders(page) {
    const token = (await page.context().cookies()).find(({ name }) => name === 'XSRF-TOKEN');
    return { ...sessionHeaders(page), 'X-XSRF-TOKEN': decodeURIComponent(token.value) };
}

async function openTranslation(page, locale, key, { compact = false } = {}) {
    await page.locator('#translation-language').selectOption(locale);
    await page.locator('#translation-search').fill(key);
    await page.locator('#translation-search').press('Enter');
    if (compact) await page.locator('summary').filter({ hasText: key }).click();
    await page.getByRole('button', { name: `Open translation for ${key}`, exact: true }).click();
    return page.getByRole('dialog', { name: 'Translation editor' });
}

async function reviewTranslation(page, headers, locale, key, text) {
    const entry = { locale, key };
    const draft = await page.request.put(api + '/translation-workspace/drafts', { headers, data: { ...entry, expected_revision: 0, text } });
    expect(draft.ok(), await draft.text()).toBe(true);
    for (const [action, expected_revision] of [['review', 1], ['approve', 2]]) {
        const update = await page.request.post(api + '/translation-workspace/' + action, { headers, data: { ...entry, expected_revision } });
        expect(update.ok(), await update.text()).toBe(true);
    }
}

test('translation input actions replace and clear the draft without submitting or publishing', async ({ browserName, context, page }) => {
    if (browserName === 'chromium') await context.grantPermissions(['clipboard-read', 'clipboard-write']);
    await page.setViewportSize({ width: 320, height: 900 });
    await signIn(page, 'admin', workspace);
    const editor = await openTranslation(page, 'lt', 'dashboard.candidate.welcome', { compact: true });
    const text = editor.getByRole('textbox', { name: 'Translated text', exact: true });
    const group = editor.getByTestId('translation-text-group');
    const copySource = group.getByRole('button', { name: 'Copy source text', exact: true });
    const clear = group.getByRole('button', { name: 'Clear field', exact: true });
    const writes = [];
    page.on('request', (request) => {
        if (new URL(request.url()).pathname.startsWith(api + '/translation-workspace/') && request.method() !== 'GET') {
            writes.push(request.method());
        }
    });

    await expect(text).toHaveValue('Sveiki sugrįžę, {name}');
    const copy = group.getByRole('button', { name: 'Copy', exact: true });
    if (browserName === 'chromium') {
        await copy.press('Space');
        await expect.poll(() => page.evaluate(() => navigator.clipboard.readText())).toBe('Sveiki sugrįžę, {name}');
    }
    await expect(copySource).toHaveAttribute('type', 'button');
    await expect(copySource).toHaveAttribute('aria-controls', 'translation-text');
    await copySource.press('Enter');
    await expect(text).toHaveValue('Welcome back, {name}');
    await expect(text).toBeFocused();
    await expect(copySource).toBeDisabled();
    await expect(editor.getByText('You have unsaved changes.', { exact: true })).toBeVisible();
    await clear.press('Space');
    await expect(text).toHaveValue('');
    await expect(text).toBeFocused();
    await expect(clear).toHaveCount(0);
    await expect(copy).toHaveCount(0);
    await expect(editor.getByTestId('translation-save')).toBeDisabled();
    await expect.poll(() => horizontalOverflow(page)).toBe(0);
    expect(writes).toEqual([]);
});

test('loads scoped hints and inserts reviewed text and glossary terms into the unsaved draft', async ({ page }) => {
    await signIn(page, 'admin', workspace);
    const headers = await mutationHeaders(page);
    const locale = 'lt';
    const key = 'jobs.search.total';
    const reviewed = 'Patikrintos: {count}';
    const preferred = 'Laisvos darbo vietos';
    await reviewTranslation(page, headers, locale, 'employer.jobs.results', reviewed);
    for (const [source_term, preferred_translation] of [['Vacancies', preferred], ['Vacanc', 'Netinkamas dalinis sutapimas']]) {
        const created = await page.request.post(`${api}/translation-terminology/glossary`, { headers, data: {
            source_locale: 'en', target_locale: locale, source_term, preferred_translation, context: 'Jobs', is_required: true,
        } });
        expect(created.ok(), await created.text()).toBe(true);
    }

    const editor = await openTranslation(page, locale, key);
    const text = editor.getByRole('textbox', { name: 'Translated text', exact: true });
    const original = await text.inputValue();
    const suggestions = editor.getByRole('button', { name: 'Translation suggestions', exact: true });
    await expect(suggestions).toHaveAttribute('aria-expanded', 'false');
    await suggestions.click();
    await expect(editor.getByText(reviewed, { exact: true })).toBeVisible();
    await expect(editor.getByText(preferred, { exact: true })).toBeVisible();
    await expect(editor.getByText('Netinkamas dalinis sutapimas')).toHaveCount(0);
    await expect(text).toHaveValue(original);

    await editor.getByRole('button', { name: 'Use translation', exact: true }).click();
    await expect(text).toHaveValue(reviewed);
    await text.evaluate((field) => field.setSelectionRange(0, 'Patikrintos'.length));
    await editor.getByRole('button', { name: 'Insert term', exact: true }).click();
    await expect(text).toHaveValue(`${preferred}: {count}`);
    await expect(editor.getByText('You have unsaved changes.', { exact: true })).toBeVisible();
    await expect(text).toBeFocused();

    const rows = await page.request.get(`${api}/translation-workspace?locale=lt&q=${key}`, { headers });
    expect(rows.ok()).toBe(true);
    const stored = (await rows.json()).data.find((item) => item.key === key);
    expect(stored.revision).toBe(0);
});

test('labels similar reviewed text after opt-in and inserts it only on request', async ({ page }) => {
    await signIn(page, 'admin', workspace);
    const headers = await mutationHeaders(page);
    const locale = 'lt';
    const key = 'navigation.public.jobs';
    const reviewed = 'Patvirtinta paieškos formuluotė';
    await reviewTranslation(page, headers, locale, 'auth.findJob', reviewed);

    const readRevision = async () => {
        const response = await page.request.get(api + '/translation-workspace', { headers, params: { locale, q: key } });
        expect(response.ok()).toBe(true);
        return (await response.json()).data.find((item) => item.key === key).revision;
    };
    const originalRevision = await readRevision();
    const editor = await openTranslation(page, locale, key);
    const text = editor.getByRole('textbox', { name: 'Translated text', exact: true });
    const original = await text.inputValue();
    await editor.getByRole('button', { name: 'Translation suggestions', exact: true }).click();
    const similar = editor.getByRole('checkbox', { name: 'Include similar matches' });
    await expect(similar).not.toBeChecked();
    await expect(editor.getByText(reviewed, { exact: true })).toHaveCount(0);
    await similar.check();

    const entry = editor.getByRole('listitem').filter({ hasText: reviewed });
    await expect(entry.getByText('Find a job', { exact: true })).toBeVisible();
    await expect(entry.getByText(/^Similar match \(\d+%\)$/)).toBeVisible();
    await expect(text).toHaveValue(original);
    await entry.getByRole('button', { name: 'Use translation', exact: true }).click();
    await expect(text).toHaveValue(reviewed);
    expect(await readRevision()).toBe(originalRevision);
});

test('uses real preview controls, interpolates safely, and contains a mobile RTL preview', async ({ page }) => {
    await page.setViewportSize({ width: 1200, height: 900 });
    await signIn(page, 'admin', workspace);
    const headers = await mutationHeaders(page);
    const created = await page.request.put(`${api}/languages/ar`, { headers, data: {
        name: 'Arabic', native_name: 'العربية', direction: 'rtl', active: false,
    } });
    expect(created.ok(), await created.text()).toBe(true);
    await page.reload();
    const editor = await openTranslation(page, 'ar', 'dashboard.candidate.welcome');
    const draft = '<em>مرحباً {name}</em>';
    await editor.getByRole('textbox', { name: 'Translated text', exact: true }).fill(draft);
    await editor.getByRole('button', { name: 'Preview context', exact: true }).click();
    await editor.getByRole('textbox', { name: 'Sample value for name' }).fill('ليلى');
    const kind = editor.getByRole('combobox', { name: 'Preview context', exact: true });
    await kind.selectOption('button');
    const sample = editor.getByTestId('translation-preview-surface');
    await expect(sample.getByRole('button', { name: '<em>مرحباً ليلى</em>', exact: true })).toBeVisible();
    await expect(sample.locator('em')).toHaveCount(0);
    await expect(sample).toHaveAttribute('lang', 'ar');
    await expect(sample).toHaveAttribute('dir', 'rtl');
    await expect(page.locator('html')).toHaveAttribute('dir', 'ltr');
    const width = editor.getByRole('combobox', { name: 'Preview width' });
    expect((await sample.boundingBox()).width).toBeGreaterThan(320);
    await width.selectOption('compact');
    expect((await sample.boundingBox()).width).toBeLessThanOrEqual(320);

    await page.setViewportSize({ width: 320, height: 900 });
    await kind.selectOption('dialog');
    const open = sample.getByRole('button', { name: 'Open', exact: true });
    await open.click();
    const modal = page.getByRole('dialog', { name: 'Dialog', exact: true });
    await expect(modal.getByText('<em>مرحباً ليلى</em>', { exact: true })).toBeVisible();
    await expect(modal.locator('[lang="ar"]')).toHaveAttribute('dir', 'rtl');
    await page.keyboard.press('Escape');
    await expect(modal).not.toBeVisible();
    await expect(open).toBeFocused();
    await expect(editor.getByRole('textbox', { name: 'Translated text', exact: true })).toHaveValue(draft);
    await kind.selectOption('button');
    await editor.getByRole('textbox', { name: 'Sample value for name' }).fill('ليلى'.repeat(30));
    await expect(sample.getByRole('button')).toBeVisible();
    expect(await sample.evaluate((node) => node.scrollWidth)).toBeLessThanOrEqual(Math.ceil((await sample.boundingBox()).width));
    expect(await horizontalOverflow(page)).toBe(0);
    const audit = await new AxeBuilder({ page }).include('#translation-context-preview')
        .withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa']).analyze();
    expect(audit.violations).toEqual([]);
});

test('opens the locale audit and shows repository-relative source locations in the editor', async ({ page }) => {
    await signIn(page, 'admin', workspace);
    await page.locator('#translation-language').selectOption('lt');
    await page.getByRole('button', { name: 'Translation audit', exact: true }).click();
    const audit = page.getByRole('dialog', { name: 'Translation audit', exact: true });
    await expect(audit.getByRole('heading', { name: 'Recent publications' })).toBeVisible();
    await expect(audit.getByText('Keys without detected usage')).toBeVisible();
    await page.keyboard.press('Escape');

    const editor = await openTranslation(page, 'lt', 'common.ui.search');
    const usage = editor.getByTestId('translation-usage');
    const path = usage.getByText(/^resources\/js\/[^:]+:\d+$/).first();
    await expect(path).not.toBeVisible();
    await usage.getByText('Source and usage', { exact: true }).click();
    await expect(usage.getByText('Source language', { exact: true })).toBeVisible();
    await expect(usage.getByText('plain_text', { exact: true })).toBeVisible();
    await expect(path).toBeVisible();
    await expect(usage.getByRole('link')).toHaveCount(0);
});
