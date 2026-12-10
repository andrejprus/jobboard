import { expect, test } from '@playwright/test';

const cases = [
    { story: 'ui-button--default', name: 'button', width: 760 },
    { story: 'ui-button--long-label', name: 'button-long-mobile', width: 390 },
    { story: 'forms-forminput--long-localized-label', name: 'input-localized-mobile', width: 390 },
    { story: 'ui-data-table--empty', name: 'table-empty', width: 760 },
];

for (const { story, name, width } of cases) {
    test(name, async ({ page }) => {
        await page.setViewportSize({ width, height: 600 });
        await page.goto(`/iframe.html?id=${story}&viewMode=story`);
        const storyCanvas = page.locator('#storybook-root');
        await expect(storyCanvas).toBeVisible();
        await expect(storyCanvas).not.toBeEmpty();
        await page.evaluate(() => document.fonts.ready);
        await expect(storyCanvas).toHaveScreenshot(`${name}.png`);
    });
}

test('Storybook uses responsive grid tokens and honors reduced motion', async ({ page }) => {
    await page.setViewportSize({ width: 760, height: 600 });
    await page.goto('/iframe.html?id=ui-grid--two-columns&viewMode=story');
    const grid = page.locator('#storybook-root .ui-grid');
    await expect(grid).toHaveCSS('column-gap', '8px');
    await expect(grid).toHaveCSS('grid-template-columns', /^\d+(?:\.\d+)?px \d+(?:\.\d+)?px$/);
    await page.setViewportSize({ width: 320, height: 600 });
    await expect(grid).toHaveCSS('grid-template-columns', /^\d+(?:\.\d+)?px$/);

    await page.emulateMedia({ reducedMotion: 'reduce' });
    await page.goto('/iframe.html?id=ui-skeleton--default&viewMode=story');
    await expect(page.locator('#storybook-root .ui-skeleton')).toHaveCSS('animation-name', 'none');
});

test('alert icons and calendar event counts remain available in forced colors', async ({ page }) => {
    await page.emulateMedia({ forcedColors: 'active' });
    await page.goto('/iframe.html?id=ui-alert--tones&viewMode=story');
    await expect(page.locator('.ui-alert[data-tone="success"] .lucide-circle-check')).toBeVisible();
    await expect(page.getByText('Application sent', { exact: true })).toBeVisible();
    await expect(page.locator('.ui-alert[data-tone="warning"] .lucide-triangle-alert')).toBeVisible();
    await expect(page.getByText('Complete your profile', { exact: true })).toBeVisible();
    await expect(page.getByRole('alert')).toContainText('Changes could not be saved');

    await page.goto('/iframe.html?id=ui-status-badge--application-statuses&viewMode=story');
    await expect(page.getByText('Hired', { exact: true })).toBeVisible();
    await expect(page.getByText('Rejected', { exact: true })).toBeVisible();

    await page.goto('/iframe.html?id=ui-calendar--default&viewMode=story');
    const day = page.getByRole('button', { name: /^Monday.*18 May 2026$/ });
    await expect(day).toHaveAccessibleDescription('Recruiter screening');
    await expect(day.locator('.ui-calendar-event-count')).toHaveText('1');
    await expect(day.locator('.ui-calendar-event-count')).toBeVisible();
    await expect(page.getByRole('gridcell', { selected: true })).toContainText('18');
});

test('a long notice keeps room for its text and dismissal at 320 pixels', async ({ page }) => {
    await page.setViewportSize({ width: 320, height: 480 });
    await page.goto('/iframe.html?id=ui-alert--dismissible&viewMode=story');
    const notice = page.locator('.ui-alert');
    const content = notice.locator('.ui-alert-content');
    const dismiss = notice.getByRole('button', { name: /Dismiss/i });
    await expect(content).toBeVisible();
    await expect(dismiss).toBeVisible();
    await expect.poll(() => content.evaluate((element) => element.clientWidth)).toBeGreaterThanOrEqual(160);
    await expect.poll(() => notice.evaluate((element) => element.scrollWidth <= element.clientWidth)).toBe(true);
});

test('document palette changes reach portaled dialogs and their keyboard focus', async ({ page }) => {
    await page.emulateMedia({ colorScheme: 'dark' });
    await page.goto('/iframe.html?id=ui-modal--default&viewMode=story');
    await expect(page.locator('html')).toHaveCSS('color-scheme', 'light');
    const palette = await page.addStyleTag({ content: `
        [data-theme='contrast-fixture'] {
            --ui-color-surface: rgb(255 251 235);
            --ui-color-primary: rgb(30 64 175);
            --ui-color-focus: rgb(29 78 216);
        }
    ` });
    await palette.evaluate((element) => document.head.prepend(element));
    await page.evaluate(() => { document.documentElement.dataset.theme = 'contrast-fixture'; });
    await page.getByRole('button', { name: 'View interview details' }).focus();
    await page.keyboard.press('Enter');
    const dialog = page.getByRole('dialog', { name: 'Interview details' });
    const action = dialog.getByRole('button', { name: 'Done' });
    await expect(dialog).toHaveCSS('background-color', 'rgb(255, 251, 235)');
    await expect(action).toBeFocused();
    await expect(action).toHaveCSS('outline-style', 'solid');
    await expect(action).toHaveCSS('outline-color', 'rgb(29, 78, 216)');
});

test('shared components expose the expected control, font and icon sizes', async ({ page }) => {
    const story = (id) => page.goto(`/iframe.html?id=${id}&viewMode=story`);
    await story('ui-button--variants');
    for (const [label, height, radius] of [['Save', 36, 6], ['Preview', 44, 8], ['Cancel', 48, 8]]) {
        const button = page.getByRole('button', { name: label, exact: true });
        await expect(button).toHaveCSS('height', `${height}px`);
        await expect(button).toHaveCSS('border-top-left-radius', `${radius}px`);
    }

    await story('forms-forminput--default');
    await expect(page.locator('#storybook-root input')).toHaveCSS('height', '44px');
    await story('ui-data-table--default');
    const row = page.locator('#storybook-root tbody tr').first();
    await expect(row).toHaveCSS('font-size', '14px');
    await expect(row).toHaveCSS('height', '52px');

    await story('ui-icon--decorative-and-sizes');
    for (const [name, size] of [['inline', 16], ['button', 18], ['navigation', 20], ['primary', 24]]) {
        await expect(page.locator(`#storybook-root .ui-icon[data-size="${name}"]`)).toHaveCSS('width', `${size}px`);
    }

    await story('ui-avatar--sizes');
    for (const [name, size] of [['sm', 32], ['md', 40], ['lg', 64], ['xl', 96], ['2xl', 128]]) {
        await expect(page.locator(`#storybook-root .ui-avatar[data-size="${name}"]`)).toHaveCSS('width', `${size}px`);
    }
});

test('compact buttons and icons expand their touch area without resizing glyphs', async ({ browser, baseURL }) => {
    const context = await browser.newContext({ baseURL, hasTouch: true, isMobile: true, viewport: { width: 390, height: 844 } });
    try {
        const page = await context.newPage();
        await page.goto('/iframe.html?id=ui-button--variants&viewMode=story');
        expect(await page.evaluate(() => matchMedia('(pointer: coarse)').matches)).toBe(true);
        const compact = page.getByRole('button', { name: 'Save', exact: true });
        await expect(compact).toHaveCSS('height', '44px');
        expect((await compact.boundingBox()).width).toBeGreaterThanOrEqual(44);
        await expect(page.locator('#storybook-root .ui-icon[data-size="button"]')).toHaveCSS('width', '18px');
    } finally {
        await context.close();
    }
});

test('a pointer can enter tooltip content and Escape dismisses it without moving focus', async ({ page }) => {
    await page.goto('/iframe.html?id=ui-tooltip--custom-trigger&viewMode=story');
    const trigger = page.getByRole('button', { name: 'Access details' });
    await trigger.hover();
    const tooltip = page.getByRole('tooltip');
    await expect(tooltip).toBeVisible();
    const bounds = await tooltip.boundingBox();
    await page.mouse.move(bounds.x + bounds.width / 2, bounds.y + bounds.height / 2, { steps: 12 });
    await expect(tooltip).toBeVisible();
    await page.keyboard.press('Escape');
    await expect(tooltip).toBeHidden();

    await page.mouse.move(0, 0);
    await page.evaluate(() => { document.documentElement.dir = 'rtl'; });
    await trigger.focus();
    await expect(tooltip).toBeVisible();
    const rtlAnchor = await trigger.boundingBox();
    const rtlTooltip = await tooltip.boundingBox();
    expect(rtlTooltip.x + rtlTooltip.width / 2).toBeCloseTo(rtlAnchor.x + rtlAnchor.width / 2, 0);
    await page.keyboard.press('Escape');
    await expect(tooltip).toBeHidden();
    await expect(trigger).toBeFocused();
});

test('native form controls use browser indicators independently of the icon registry', async ({ page }) => {
    await page.goto('/iframe.html?id=forms-formcheckbox--default&viewMode=story');
    const choice = page.getByRole('checkbox');
    await choice.focus();
    await page.keyboard.press('Space');
    await expect(choice).toBeChecked();
    await expect(choice).toHaveCSS('appearance', 'auto');
    await expect(choice).toHaveCSS('background-image', 'none');

    await page.goto('/iframe.html?id=forms-formselect--default&viewMode=story');
    const select = page.getByRole('combobox', { name: /Work format/ });
    await expect(select).toHaveCSS('appearance', 'auto');
    await expect(select).toHaveCSS('background-image', 'none');
    await select.selectOption('hybrid');
    await expect(select).toHaveValue('hybrid');
});
