import AxeBuilder from '@axe-core/playwright';
import { expect, test } from '@playwright/test';
import { expectPageReadyForContrast, horizontalOverflow, signIn } from './helpers';

const publishedPrimary = (page) => page.locator('html').evaluate((element) =>
    getComputedStyle(element).getPropertyValue('--ui-color-primary').trim().toUpperCase());
const fontSize = (locator) => locator.evaluate((element) => Number.parseFloat(getComputedStyle(element).fontSize));

test('surfaces share a light palette, nested panels stay flat and focus survives forced colors', async ({ page }) => {
    await page.setViewportSize({ width: 390, height: 844 });
    await page.goto('/login?lang=en');
    const login = page.locator('main#main .sign-in-layout');
    await expect(login).toBeVisible();
    await expect(page.locator('html')).toHaveCSS('color-scheme', 'light only');
    await expect(login).not.toHaveCSS('box-shadow', 'none');
    await expect(login.locator('> .ui-card')).toHaveCSS('box-shadow', 'none');
    const menu = page.getByRole('button', { name: 'Open main menu' });
    await menu.press('Enter');
    const dialog = page.getByRole('dialog');
    await expect(dialog).toBeVisible();
    await expect(dialog).not.toHaveCSS('box-shadow', 'none');
    await page.keyboard.press('Escape');
    await expect(menu).toBeFocused();

    await page.goto('/faq?lang=lt');
    const intro = page.locator('main#main .faq-intro');
    const group = page.locator('main#main .faq-group').first();
    const surface = intro.locator('.form-input-layout:has(> #faq-query)');
    const input = surface.locator('#faq-query');
    await expect(group).toBeVisible();
    for (const element of [intro, group, surface]) await expect(element).not.toHaveCSS('box-shadow', 'none');
    await input.focus();
    await expect(surface).toHaveCSS('outline-style', 'solid');
    await expect(input).toHaveCSS('box-shadow', 'none');
    await expect(input).toHaveCSS('outline-style', 'none');
    await expect.poll(() => horizontalOverflow(page)).toBe(0);

    await page.emulateMedia({ forcedColors: 'active' });
    if (await page.evaluate(() => matchMedia('(forced-colors: active)').matches)) {
        await expect(group).toHaveCSS('box-shadow', 'none');
        await expect(surface).toHaveCSS('outline-style', 'solid');
        await expect(input).toBeFocused();
    }
});

test('theme input actions restore one value locally and keep the published preview unchanged', async ({ page }) => {
    await page.setViewportSize({ width: 320, height: 900 });
    await signIn(page, 'admin', '/admin/themes');
    const color = page.getByRole('textbox', { name: 'Primary action', exact: true });
    const hover = page.getByRole('textbox', { name: 'Primary action on hover', exact: true });
    const headings = page.getByRole('spinbutton', { name: 'Card titles' });
    const resetColor = page.getByRole('button', { name: 'Reset Primary action to default' });
    const resetHeadings = page.getByRole('button', { name: 'Reset Card titles to default' });
    await expect(color).toHaveValue('#2563EB');
    await expect(resetColor).toHaveCount(0);
    await expect(resetHeadings).toHaveCount(0);
    await page.getByRole('button', { name: 'Compare with published theme' }).click();

    const writes = [];
    page.on('request', (request) => {
        if (new URL(request.url()).pathname === '/api/v1/admin/themes' && request.method() !== 'GET') writes.push(request.method());
    });
    await color.fill('#1E40AF');
    await hover.fill('#1E3A8A');
    await headings.fill('120');
    await expect(resetColor).toHaveAttribute('type', 'button');
    await resetColor.focus();
    await expect(page.getByRole('tooltip')).toHaveText('Reset Primary action to default');
    await resetColor.press('Enter');
    await expect(color).toHaveValue('#2563EB');
    await expect(color).toBeFocused();
    await expect(hover).toHaveValue('#1E3A8A');
    await expect(headings).toHaveValue('120');
    await resetHeadings.press('Space');
    await expect(headings).toHaveValue('100');
    await expect(headings).toBeFocused();
    await expect(page.getByTestId('theme-preview-published').getByTestId('theme-preview-search')).toHaveCSS('background-color', 'rgb(37, 99, 235)');
    await expect(page.getByRole('button', { name: 'Save draft', exact: true })).toBeEnabled();
    await expect.poll(() => horizontalOverflow(page)).toBe(0);
    expect(writes).toEqual([]);
});

test('theme copy action writes only the selected valid draft color to the clipboard', async ({ browserName, context, page }) => {
    test.skip(browserName !== 'chromium', 'Clipboard permission overrides are available in Chromium.');
    await context.grantPermissions(['clipboard-read', 'clipboard-write']);
    await signIn(page, 'admin', '/admin/themes');
    const input = page.getByRole('textbox', { name: 'Primary action', exact: true });
    const copy = page.getByRole('button', { name: 'Copy color for Primary action', exact: true });
    await input.fill('#invalid');
    await expect(copy).toBeDisabled();
    await input.fill('#1E40AF');
    await expect(input).toHaveValue('#1E40AF');
    await expect(copy).toBeEnabled();
    await copy.press('Space');
    await expect.poll(() => page.evaluate(() => navigator.clipboard.readText())).toBe('#1E40AF');
    await expect(input).toHaveValue('#1E40AF');
    await expect(page.getByRole('button', { name: 'Save draft', exact: true })).toBeEnabled();
    await expect(page.getByRole('button', { name: 'Publish theme', exact: true })).toBeDisabled();

    await page.evaluate(() => {
        navigator.clipboard.writeText = () => Promise.reject(new DOMException('Denied', 'NotAllowedError'));
    });
    await copy.press('Enter');
    await expect(input).toBeFocused();
    expect(await input.evaluate((field) => [field.selectionStart, field.selectionEnd])).toEqual([0, 7]);
});

test('administrator edits, publishes, and restores the public light theme', async ({ browser, page, baseURL }, testInfo) => {
    const errors = [];
    page.on('pageerror', (error) => errors.push(error.message));
    const visitor = await browser.newPage({ baseURL });

    try {
        await page.setViewportSize({ width: 1440, height: 900 });
        await signIn(page, 'admin', '/admin/themes');
        await expect(page.getByRole('heading', { name: 'Light theme', level: 1 })).toBeVisible();
        await expect(page).toHaveURL(/\/admin\/themes$/);
        const primary = page.getByRole('textbox', { name: 'Primary action', exact: true });
        const pageHeading = page.getByRole('spinbutton', { name: 'Page headings', exact: true });
        const sectionHeading = page.getByRole('spinbutton', { name: 'Section headings', exact: true });
        const cardHeading = page.getByRole('spinbutton', { name: 'Card titles', exact: true });
        const bodyText = page.getByRole('spinbutton', { name: 'Body text', exact: true });
        const save = page.getByRole('button', { name: 'Save draft', exact: true });
        const publish = page.getByRole('button', { name: 'Publish theme', exact: true });
        await expect(primary).toHaveValue('#2563EB');
        await expect(pageHeading).toHaveValue('100');
        await expect(sectionHeading).toHaveValue('100');
        await expect(cardHeading).toHaveValue('100');
        await expect(bodyText).toHaveValue('100');
        await visitor.setViewportSize({ width: 320, height: 900 });
        expect((await visitor.goto('/')).ok()).toBe(true);
        const visitorBodyCopy = visitor.locator('#home-title + p');
        await expect(visitorBodyCopy).toBeVisible();
        const initialBodySize = await fontSize(visitorBodyCopy);
        expect((await visitor.goto('/jobs')).ok()).toBe(true);
        await expect.poll(() => publishedPrimary(visitor)).toBe('#2563EB');
        const visitorHeading = visitor.getByRole('heading', { level: 1 });
        const visitorCard = visitor.getByTestId('job-card').first().getByRole('heading');
        await expect(visitorCard).toBeVisible();
        const initialHeadingSize = await fontSize(visitorHeading);
        const initialCardSize = await fontSize(visitorCard);
        const previewHeading = page.getByTestId('theme-preview-page-heading');
        const previewSection = page.getByTestId('theme-preview-section-heading');
        const initialPreviewHeading = await fontSize(previewHeading);
        const initialPreviewSection = await fontSize(previewSection);
        const draftPreview = page.getByTestId('theme-preview');
        const publishedPreview = page.getByTestId('theme-preview-published');
        const comparison = page.getByRole('button', { name: 'Compare with published theme' });
        await expect(publishedPreview).toBeHidden();
        await comparison.press('Enter');
        await expect(comparison).toHaveAttribute('aria-expanded', 'true');
        await expect(publishedPreview).toBeVisible();
        await expect(publishedPreview.getByTestId('theme-preview-search')).toHaveCSS('background-color', 'rgb(37, 99, 235)');
        await draftPreview.getByRole('searchbox', { name: 'Keyword' }).fill('QA analyst');
        await expect(draftPreview.getByTestId('theme-preview-search')).toHaveAttribute('href', '/jobs/_/q/QA%20analyst');
        await expect(publishedPreview.getByRole('searchbox', { name: 'Keyword' })).toHaveValue('QA analyst');

        const colorPicker = page.getByLabel('Choose a color for Primary action', { exact: true });
        await colorPicker.fill('#1d4ed8');
        await expect(primary).toHaveValue('#1D4ED8');
        await expect(draftPreview.getByTestId('theme-preview-search')).toHaveCSS('background-color', 'rgb(29, 78, 216)');
        await expect(publishedPreview.getByTestId('theme-preview-search')).toHaveCSS('background-color', 'rgb(37, 99, 235)');
        await page.getByRole('button', { name: 'Reset Actions to defaults' }).click();
        await expect(primary).toHaveValue('#2563EB');
        await expect(save).toBeDisabled();

        await primary.fill('#FFFFFF');
        await expect(publish).toBeDisabled();
        await save.focus();
        await page.keyboard.press('Enter');
        await expect(page.getByRole('status')).toContainText('Draft saved.');
        await publish.click();
        await expect(primary).toHaveAttribute('aria-invalid', 'true');
        await expect(page.getByRole('alert', { name: /Please check the form/ })).toContainText('contrast');
        expect((await visitor.reload()).ok()).toBe(true);
        await expect.poll(() => publishedPrimary(visitor)).toBe('#2563EB');

        await primary.fill('#1D4ED8');
        await pageHeading.fill('125');
        await sectionHeading.fill('120');
        await cardHeading.fill('120');
        await bodyText.fill('115');
        await expect.poll(() => fontSize(previewHeading)).toBeCloseTo(initialPreviewHeading * 1.25, 1);
        await expect.poll(() => fontSize(previewSection)).toBeCloseTo(initialPreviewSection * 1.2, 1);
        await expect(page.getByTestId('theme-preview')).toHaveCSS('--ui-color-primary', '#1D4ED8');
        await expect.poll(() => fontSize(draftPreview.getByTestId('theme-preview-body-text'))).toBeCloseTo(initialBodySize * 1.15, 1);
        await expect.poll(() => fontSize(publishedPreview.getByTestId('theme-preview-body-text'))).toBeCloseTo(initialBodySize, 2);
        await save.click();
        await expect(page.getByRole('status')).toContainText('Draft saved.');
        await expect(publishedPreview.getByTestId('theme-preview-search')).toHaveCSS('background-color', 'rgb(37, 99, 235)');
        await page.evaluate(() => window.scrollTo(0, 0));
        await page.screenshot({ path: testInfo.outputPath('editor-comparison.png'), fullPage: true });
        expect((await visitor.reload()).ok()).toBe(true);
        await expect.poll(() => fontSize(visitorHeading)).toBeCloseTo(initialHeadingSize, 2);
        await expect.poll(() => fontSize(visitorCard)).toBeCloseTo(initialCardSize, 2);
        await publish.click();
        await expect(page.getByRole('status')).toContainText('Theme published.');
        await expect.poll(() => publishedPrimary(page)).toBe('#1D4ED8');
        expect((await visitor.reload()).ok()).toBe(true);
        await expect.poll(() => publishedPrimary(visitor)).toBe('#1D4ED8');
        await expect.poll(() => fontSize(visitorHeading)).toBeCloseTo(initialHeadingSize * 1.25, 1);
        await expect.poll(() => fontSize(visitorCard)).toBeCloseTo(initialCardSize * 1.2, 1);
        await expect.poll(() => horizontalOverflow(visitor)).toBe(0);
        await visitor.locator('html').evaluate((element) => { element.style.fontSize = '200%'; });
        await expect.poll(() => fontSize(visitorHeading)).toBeGreaterThan(initialHeadingSize * 2);
        await expect.poll(() => visitorHeading.evaluate((element) => element.scrollWidth <= element.clientWidth)).toBe(true);
        await visitor.locator('html').evaluate((element) => { element.style.removeProperty('font-size'); });
        expect((await visitor.goto('/')).ok()).toBe(true);
        await expect.poll(() => fontSize(visitorBodyCopy)).toBeCloseTo(initialBodySize * 1.15, 1);
        await expect.poll(() => horizontalOverflow(visitor)).toBe(0);
        await page.evaluate(() => window.scrollTo(0, 0));
        await page.screenshot({ path: testInfo.outputPath('editor-desktop.png'), fullPage: true });

        await page.setViewportSize({ width: 320, height: 844 });
        await expect.poll(() => horizontalOverflow(page)).toBe(0);
        await page.evaluate(() => window.scrollTo(0, 0));
        await page.screenshot({ path: testInfo.outputPath('editor-mobile.png'), fullPage: true });
        await page.getByRole('button', { name: 'Restore and publish publication 1', exact: true }).click();
        const dialog = page.getByRole('alertdialog', { name: 'Restore this version?' });
        await expect(dialog.getByRole('button', { name: 'Cancel' })).toBeFocused();
        await dialog.getByRole('button', { name: 'Restore and publish', exact: true }).click();
        await expect(page.getByRole('status')).toContainText('Previous theme restored and published.');
        await expect(primary).toHaveValue('#2563EB');
        await expect(pageHeading).toHaveValue('100');
        await expect(sectionHeading).toHaveValue('100');
        await expect(cardHeading).toHaveValue('100');
        await expect(bodyText).toHaveValue('100');
        const currentPublication = page.getByRole('region', { name: 'Publication history' }).getByRole('listitem')
            .filter({ hasText: 'Currently published' });
        await expect(currentPublication.getByText('Restored from publication 1', { exact: true })).toBeVisible();
        expect((await visitor.reload()).ok()).toBe(true);
        await expect.poll(() => fontSize(visitorBodyCopy)).toBeCloseTo(initialBodySize, 2);
        expect((await visitor.goto('/jobs')).ok()).toBe(true);
        await expect.poll(() => publishedPrimary(visitor)).toBe('#2563EB');
        await expect.poll(() => fontSize(visitorHeading)).toBeCloseTo(initialHeadingSize, 2);
        await expect.poll(() => fontSize(visitorCard)).toBeCloseTo(initialCardSize, 2);
        expect(errors).toEqual([]);
    } finally {
        await visitor.close();
    }
});

test('administrator checks component variants against the published theme without writing data', async ({ page }, testInfo) => {
    await page.setViewportSize({ width: 1920, height: 1080 });
    await signIn(page, 'admin', '/admin/themes');
    const sample = page.getByRole('combobox', { name: 'Preview sample' });
    await expect(sample).toHaveValue('search');
    const writes = [];
    page.on('request', (request) => {
        if (new URL(request.url()).pathname.startsWith('/api/v1/') && !['GET', 'HEAD', 'OPTIONS'].includes(request.method())) {
            writes.push(request.method() + ' ' + new URL(request.url()).pathname);
        }
    });

    await sample.selectOption('components');
    const draft = page.getByTestId('theme-preview');
    const published = page.getByTestId('theme-preview-published');
    const size = page.getByRole('combobox', { name: 'Preview width' });
    const state = page.getByRole('combobox', { name: 'Component state' });
    const details = draft.getByTestId('playground-details');
    const table = draft.getByRole('table', { name: 'Sample vacancies' });
    await expect(table.getByText('Software engineer')).toBeVisible();
    await expect(table.getByText('Product designer')).toBeVisible();
    await expect(table.getByTestId('status-badge').first()).toHaveAttribute('data-tone', 'success');

    await page.getByRole('textbox', { name: 'Primary action', exact: true }).fill('#1D4ED8');
    await page.getByRole('button', { name: 'Compare with published theme' }).click();
    await expect(details).toHaveCSS('background-color', 'rgb(29, 78, 216)');
    await expect(published.getByTestId('playground-details')).toHaveCSS('background-color', 'rgb(37, 99, 235)');
    const cardHeading = page.getByRole('spinbutton', { name: 'Card titles', exact: true });
    const bodyText = page.getByRole('spinbutton', { name: 'Body text', exact: true });
    const currentCardSize = await fontSize(published.getByTestId('theme-playground-card-heading'));
    const currentBodySize = await fontSize(published.getByTestId('theme-playground-body-text'));
    await cardHeading.fill('120');
    await bodyText.fill('115');
    await expect.poll(() => fontSize(draft.getByTestId('theme-playground-card-heading'))).toBeCloseTo(currentCardSize * 1.2, 1);
    await expect.poll(() => fontSize(draft.getByTestId('theme-playground-body-text'))).toBeCloseTo(currentBodySize * 1.15, 1);
    await expect.poll(() => fontSize(published.getByTestId('theme-playground-card-heading'))).toBeCloseTo(currentCardSize, 2);
    await expect.poll(() => fontSize(published.getByTestId('theme-playground-body-text'))).toBeCloseTo(currentBodySize, 2);
    const search = draft.getByRole('searchbox', { name: 'Search', exact: true });
    await search.fill('software');
    await expect(published.getByRole('searchbox', { name: 'Search', exact: true })).toHaveValue('software');
    await expect(table.getByText('Product designer')).toHaveCount(0);
    await details.press('Enter');
    await expect(draft.getByText('Visible vacancies: 1')).toBeVisible();
    await page.keyboard.press('Escape');
    await expect(details).toBeFocused();
    await expect(draft.getByText('Visible vacancies: 1')).toBeHidden();
    await search.clear();
    await draft.getByRole('combobox', { name: 'Status', exact: true }).selectOption('paused');
    await expect(table.getByText('Product designer')).toBeVisible();
    await expect(table.getByText('Software engineer')).toHaveCount(0);
    await draft.getByRole('combobox', { name: 'Status', exact: true }).selectOption('');

    await size.selectOption('tablet');
    await expect(draft.locator('[data-preview-size="tablet"]')).toHaveCSS('max-width', '768px');
    await size.selectOption('phone');
    await expect(draft.locator('[data-preview-size="phone"]')).toHaveCSS('max-width', '384px');
    await expect(table).toBeHidden();
    await draft.locator('summary').filter({ hasText: 'Software engineer' }).click();
    await expect(draft.getByTestId('status-badge').first()).toBeVisible();
    await page.evaluate(() => window.scrollTo(0, 0));
    await page.screenshot({ path: testInfo.outputPath('playground-phone.png'), fullPage: true });
    await size.selectOption('desktop');

    await state.selectOption('loading');
    await expect(draft.getByTestId('table-skeleton').first()).toBeVisible();
    await expect(details).toBeDisabled();
    await state.selectOption('empty');
    await expect(draft.getByText('No sample vacancies match the current filters.')).toBeVisible();
    await state.selectOption('error');
    await expect(search).toHaveAttribute('aria-invalid', 'true');
    await draft.getByRole('button', { name: /retry/i }).click();
    await expect(state).toHaveValue('ready');
    await state.selectOption('disabled');
    await expect(search).toBeDisabled();
    await expect(details).toBeDisabled();
    await state.selectOption('selected');
    const selected = draft.getByRole('checkbox', { name: /Software engineer/i });
    const publishedSelection = published.getByRole('checkbox', { name: /Software engineer/i });
    await expect(selected).toBeChecked();
    await expect(publishedSelection).toBeChecked();
    await selected.uncheck();
    await expect(selected).not.toBeChecked();
    await expect(publishedSelection).not.toBeChecked();
    await selected.check();
    await page.evaluate(() => window.scrollTo(0, 0));
    await page.screenshot({ path: testInfo.outputPath('playground-desktop.png'), fullPage: true });

    await page.setViewportSize({ width: 320, height: 844 });
    await expect.poll(() => horizontalOverflow(page)).toBe(0);
    await page.evaluate(() => window.scrollTo(0, 0));
    await page.screenshot({ path: testInfo.outputPath('playground-mobile.png'), fullPage: true });
    await sample.selectOption('search');
    await expect(draft.getByTestId('theme-preview-search')).toBeVisible();
    expect(writes).toEqual([]);
    await page.reload();
    await expect(page.getByRole('textbox', { name: 'Primary action', exact: true })).toHaveValue('#2563EB');
    await expect(cardHeading).toHaveValue('100');
    await expect(bodyText).toHaveValue('100');
    await expect(sample).toHaveValue('search');
});

for (const sample of ['search', 'components']) {
    test(`theme editor and ${sample} preview pass accessibility checks`, async ({ page, browserName }) => {
        await page.setViewportSize({ width: 390, height: 844 });
        await signIn(page, 'admin', '/admin/themes');
        await page.getByRole('combobox', { name: 'Preview sample' }).selectOption(sample);
        await page.getByRole('button', { name: 'Compare with published theme' }).click();
        const draft = page.getByTestId('theme-preview');
        if (sample === 'components') {
            await draft.getByTestId('playground-details').click();
            await expect(draft.getByText('Visible vacancies: 2')).toBeVisible();
        } else {
            await expect(draft.getByTestId('theme-preview-search')).toBeVisible();
        }
        await expectPageReadyForContrast(page);
        const axe = new AxeBuilder({ page }).include('main').withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa']);
        if (browserName === 'firefox') axe.setLegacyMode();
        const audit = await axe.analyze();
        expect(audit.violations).toEqual([]);
    });
}
