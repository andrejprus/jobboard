import AxeBuilder from '@axe-core/playwright';
import { expect, test } from '@playwright/test';
import { expectPageReadyForContrast, horizontalOverflow, signIn } from './helpers';

const actions = page => page.getByTestId('settings-actions');
const undo = page => actions(page).getByRole('button', { name: 'Undo', exact: true });
const selectSection = (page, id) => page.getByTestId('settings-navigation').locator('[aria-controls="' + id + '"]').click();

async function save(page, endpoint) {
    const saved = page.waitForResponse(response => response.request().method() === 'PATCH'
        && new URL(response.url()).pathname === '/api/v1/admin/' + endpoint);
    await actions(page).getByRole('button', { name: /^Save (settings|draft)$/ }).click();
    if (endpoint === 'page-sections/job-details') await page.getByRole('alertdialog').getByRole('button', { name: 'Save settings', exact: true }).click();
    expect((await saved).ok()).toBe(true);
    await expect(undo(page)).toHaveCount(0);
}

async function responsive(page, testInfo) {
    for (const width of [1440, 320]) {
        await page.setViewportSize({ width, height: 900 });
        await expectPageReadyForContrast(page);
        await expect.poll(() => horizontalOverflow(page)).toBe(0);
        const audit = await new AxeBuilder({ page }).include('main')
            .withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa']).analyze();
        expect(audit.violations).toEqual([]);
        await page.screenshot({ path: testInfo.outputPath(width + '.png') });
    }
}

test('platform settings navigate by group, validate, undo, save and reopen', async ({ page }, testInfo) => {
    await signIn(page, 'admin', '/admin/settings');
    const headline = page.locator('[name=candidate_headline_max]');
    const initial = await headline.inputValue();
    const next = initial === '85' ? '90' : '85';
    await responsive(page, testInfo);
    await selectSection(page, 'dates');
    await expect(page.locator('#dates')).toBeFocused();
    await selectSection(page, 'general');
    await headline.fill('0');
    await actions(page).getByRole('button', { name: 'Save settings' }).click();
    await expect(headline).toHaveAttribute('aria-invalid', 'true');
    await undo(page).click();
    await expect(headline).toHaveValue(initial);
    await expect(headline).not.toHaveAttribute('aria-invalid', 'true');
    await headline.fill(next);
    await save(page, 'settings');
    await page.reload();
    await expect(headline).toHaveValue(next);
    await headline.fill(initial);
    await save(page, 'settings');
});

test('theme changes validate, undo and persist as a draft without publishing', async ({ page }, testInfo) => {
    await signIn(page, 'admin', '/admin/themes');
    const color = page.getByRole('textbox', { name: 'Primary action', exact: true });
    const initial = await color.inputValue();
    await responsive(page, testInfo);
    await color.fill('#0000');
    await actions(page).getByRole('button', { name: 'Save draft' }).click();
    await expect(color).toHaveAttribute('aria-invalid', 'true');
    await undo(page).click();
    await expect(color).toHaveValue(initial);
    await color.fill('#1351A9');
    await expect(actions(page).getByRole('button', { name: 'Publish theme' })).toBeDisabled();
    await selectSection(page, 'theme-preview-panel');
    await expect(page.getByTestId('theme-preview')).toHaveCSS('--ui-color-primary', '#1351A9');
    await save(page, 'themes');
    await page.reload();
    await expect(color).toHaveValue('#1351A9');
    expect(await page.locator('html').evaluate(node => getComputedStyle(node).getPropertyValue('--ui-color-primary').trim())).not.toBe('#1351A9');
    await color.fill(initial);
    await save(page, 'themes');
});

test('sections preview follows edits, saves the new layout and protects unsaved work on navigation', async ({ page }, testInfo) => {
    await signIn(page, 'admin', '/admin/page-sections');
    const benefits = page.getByRole('checkbox', { name: 'Benefits', exact: true });
    const preview = page.getByTestId('section-preview').getByRole('button', { name: 'Benefits', exact: true });
    await expect(benefits).toBeChecked();
    await responsive(page, testInfo);
    await benefits.uncheck();
    await expect(preview).toHaveCount(0);
    await undo(page).click();
    await preview.click();
    await expect(benefits).toBeFocused();
    await benefits.uncheck();
    await save(page, 'page-sections/job-details');
    await page.reload();
    await expect(benefits).not.toBeChecked();
    await benefits.check();
    await save(page, 'page-sections/job-details');
    await benefits.uncheck();
    const jobs = page.locator('main a[href="/admin/jobs"]').first();
    await jobs.click();
    const guard = page.getByRole('alertdialog');
    await guard.getByRole('button', { name: 'Cancel' }).click();
    await expect(benefits).not.toBeChecked();
    await jobs.click();
    await guard.getByRole('button', { name: 'Discard unsaved changes' }).click();
    await expect(page).toHaveURL(/\/admin\/jobs$/);
});
