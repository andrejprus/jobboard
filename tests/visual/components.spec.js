import { expect, test } from '@playwright/test';
import { fileURLToPath } from 'node:url';
import { horizontalOverflow } from '../e2e/helpers';

const cases = [
    { story: 'ui-button--default', name: 'button', width: 760 },
    { story: 'ui-button--long-label', name: 'button-long-mobile', width: 390 },
    { story: 'forms-forminput--long-localized-label', name: 'input-localized-mobile', width: 390 },
    { story: 'ui-data-table--empty', name: 'table-empty', width: 760 },
    { story: 'jobs-job-header--default', name: 'job-header', width: 760 },
    { story: 'jobs-job-header--mobile', name: 'job-header-long-mobile', width: 390 },
    { story: 'jobs-discovery-branches--regions', name: 'discovery-regions', width: 1200 },
    { story: 'jobs-discovery-branches--mobile', name: 'discovery-long-mobile', width: 320 },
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

test('a loading form uses control-sized placeholders and fits a narrow screen', async ({ page }) => {
    await page.setViewportSize({ width: 320, height: 600 });
    await page.goto('/iframe.html?id=ui-loading-state--form&viewMode=story');
    await expect(page.getByRole('status')).toContainText('Loading');
    const controls = page.locator('.ui-skeleton[data-shape="control"]');
    await expect(controls).toHaveCount(4);
    await expect(controls.first()).toHaveCSS('height', '44px');
    expect(await horizontalOverflow(page)).toBe(0);
});

test('a search action clears the field by keyboard and restores focus on a phone', async ({ page }) => {
    await page.setViewportSize({ width: 320, height: 640 });
    await page.goto('/iframe.html?id=forms-formsearchinput--clear-with-keyboard&viewMode=story');
    const search = page.getByRole('searchbox', { name: 'Search vacancies' });
    await expect(search).toBeFocused();
    await expect(search).toHaveValue('');
    expect(await horizontalOverflow(page)).toBe(0);
});

test('a local image can be edited without leaving the file field', async ({ page }) => {
    await page.setViewportSize({ width: 320, height: 640 });
    await page.goto('/iframe.html?id=forms-formimageupload--default&viewMode=story');
    const file = fileURLToPath(new URL('../../public/pwa/jobboard-share.png', import.meta.url));
    await page.getByLabel('Profile photo').setInputFiles(file);
    const edit = page.getByRole('button', { name: 'Edit selected image' });
    await edit.press('Enter');
    const dialog = page.getByRole('dialog', { name: 'Edit selected image' });
    await dialog.getByRole('img').waitFor();
    await dialog.getByRole('button', { name: 'Rotate clockwise' }).press('Enter');
    await dialog.getByRole('checkbox', { name: 'Square crop' }).check();
    await dialog.getByRole('button', { name: 'Use edited image' }).click();
    await expect(edit).toBeFocused();
    const image = page.getByRole('img', { name: 'Profile photo preview: jobboard-share.png' });
    await expect(image).toHaveJSProperty('naturalWidth', 630);
    await expect(image).toHaveJSProperty('naturalHeight', 630);
    expect(await horizontalOverflow(page)).toBe(0);
});

test('form error summary moves focus to the field and allows keyboard navigation to another error', async ({ page }) => {
    await page.goto('/iframe.html?id=forms-formerrorsummary--focus-and-jump&viewMode=story');
    const email = page.getByRole('textbox', { name: 'Recruiter email' });
    await expect(email).toBeFocused();
    await expect(email).toHaveAccessibleDescription('Enter the recruiter’s work email address.');
    await page.getByRole('button', { name: 'Enter a vacancy title.' }).press('Enter');
    await expect(page.getByRole('textbox', { name: 'Vacancy title' })).toBeFocused();
});

test('alert icons and calendar event counts remain available in forced colors', async ({ page }) => {
    await page.emulateMedia({ forcedColors: 'active' });
    await page.goto('/iframe.html?id=ui-alert--tones&viewMode=story');
    await expect(page.locator('.ui-alert[data-tone="success"] svg.tabler-icon-circle-check')).toBeVisible();
    await expect(page.getByText('Application sent', { exact: true })).toBeVisible();
    await expect(page.locator('.ui-alert[data-tone="warning"] svg.tabler-icon-alert-triangle')).toBeVisible();
    await expect(page.getByText('Complete your profile', { exact: true })).toBeVisible();
    await expect(page.getByRole('alert')).toContainText('Changes could not be saved');

    await page.goto('/iframe.html?id=ui-status-badge--application-statuses&viewMode=story');
    await expect(page.getByText('Hired', { exact: true })).toBeVisible();
    await expect(page.getByText('Rejected', { exact: true })).toBeVisible();

    await page.goto('/iframe.html?id=ui-calendar--default&viewMode=story');
    const day = page.getByRole('button', { name: /^Monday.*18 May 2026$/ });
    const cell = page.getByRole('gridcell', { selected: true }).filter({ has: day });
    await expect(day).toHaveAccessibleDescription('Recruiter screening');
    await expect(cell.locator('.ui-calendar-event-count')).toHaveText('1');
    await expect(cell.locator('.ui-calendar-event-count')).toBeVisible();
    await expect(cell).toContainText('18');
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

test('typographic roles keep their size and weight on desktop and mobile', async ({ page }) => {
    await page.goto('/iframe.html?id=ui-heading--hierarchy&viewMode=story');
    const titles = page.locator('#storybook-root');
    for (const width of [320, 1440]) {
        await page.setViewportSize({ width, height: 600 });
        for (const [level, minimum, maximum, weight] of [
            [1, 28, 32, '700'],
            [2, 28, 32, '700'],
            [3, 18, 22, '600'],
            [4, 16, 18, '600'],
        ]) {
            const heading = titles.getByRole('heading', { level });
            await expect(heading).toHaveCSS('font-weight', weight);
            const size = await heading.evaluate((element) => parseFloat(getComputedStyle(element).fontSize));
            expect(size).toBeGreaterThanOrEqual(minimum);
            expect(size).toBeLessThanOrEqual(maximum);
        }
    }

    await page.goto('/iframe.html?id=ui-text--scales-and-tones&viewMode=story');
    const story = page.locator('#storybook-root');
    const paragraph = story.getByText('System design with the backend team', { exact: true });
    await expect(paragraph).toHaveCSS('font-size', '16px');
    await expect(paragraph).toHaveCSS('line-height', '26.4px');
    await expect(paragraph).toHaveCSS('font-weight', '400');
    const emphasis = story.getByText('Please join via the calendar invitation.', { exact: true });
    await expect(emphasis).toHaveCSS('font-size', '14px');
    await expect(emphasis).toHaveCSS('font-weight', '500');
    await expect(story.getByText('09:00', { exact: true })).toHaveCSS('font-size', '13px');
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
    const input = page.locator('#storybook-root input');
    await expect(input).toHaveCSS('height', '44px');
    await expect(input).toHaveCSS('border-radius', '8px');
    await story('ui-data-table--default');
    const row = page.locator('#storybook-root tbody tr').first();
    await expect(row).toHaveCSS('font-size', '14px');
    await expect(row).toHaveCSS('height', '44px');

    await story('ui-icon--decorative-and-sizes');
    for (const [name, size] of [['inline', 16], ['button', 18], ['navigation', 20], ['primary', 24]]) {
        const icon = page.locator(`#storybook-root svg.ui-icon[data-size="${name}"]`);
        await expect(icon).toHaveCSS('width', `${size}px`);
        await expect(icon).toHaveCSS('height', `${size}px`);
    }

    await story('ui-icon--workplace-and-keyboard');
    for (const [label, glyph] of [['Work from home', 'home'], ['Remote work', 'device-laptop'], ['Keyboard shortcuts', 'keyboard']]) {
        const icon = page.getByRole('img', { name: label });
        await expect(icon).toHaveClass(new RegExp(`\\btabler-icon-${glyph}\\b`));
        await expect(icon).toHaveCSS('stroke-width', '2px');
        await expect(icon).toHaveCSS('stroke', await icon.evaluate((element) => getComputedStyle(element.parentElement).color));
    }

    await story('ui-avatar--sizes');
    for (const [name, size] of [['sm', 32], ['md', 40], ['lg', 64], ['xl', 96], ['2xl', 128]]) {
        const avatar = page.locator(`#storybook-root .ui-avatar[data-size="${name}"]`);
        await expect(avatar).toHaveCSS('width', `${size}px`);
        await expect(avatar).toHaveCSS('height', `${size}px`);
    }
});

test('stack and grid use the shared spacing scale and surfaces use named corner radii', async ({ page }) => {
    for (const [story, selector] of [['ui-stack--default', '.ui-stack'], ['ui-grid--default', '.ui-grid']]) {
        await page.goto(`/iframe.html?id=${story}&viewMode=story`);
        const layout = page.locator(`#storybook-root ${selector}`);
        for (const [step, pixels] of [[0, 0], [1, 4], [2, 8], [3, 12], [4, 16], [5, 20], [6, 24], [8, 32], [10, 40], [12, 48], [16, 64], [20, 80]]) {
            await layout.evaluate((element, value) => { element.dataset.gap = String(value); }, step);
            await expect(layout).toHaveCSS('gap', `${pixels}px`);
        }
    }

    await page.goto('/iframe.html?id=ui-card--default&viewMode=story');
    const card = page.locator('#storybook-root .ui-card');
    await expect(card).toHaveCSS('border-radius', '8px');
    await page.evaluate(() => { document.documentElement.dataset.uiCardRadius = 'soft'; });
    await expect(card).toHaveCSS('border-radius', '12px');
    await page.goto('/iframe.html?id=ui-modal--default&viewMode=story');
    await page.getByRole('button', { name: 'View interview details' }).click();
    await expect(page.getByRole('dialog')).toHaveCSS('border-radius', '16px');
});

test('compact buttons, menu items and table sorting expand their touch area without resizing glyphs', async ({ browser, baseURL }) => {
    const context = await browser.newContext({ baseURL, hasTouch: true, isMobile: true, viewport: { width: 390, height: 844 } });
    try {
        const page = await context.newPage();
        await page.goto('/iframe.html?id=ui-button--variants&viewMode=story');
        expect(await page.evaluate(() => matchMedia('(pointer: coarse)').matches)).toBe(true);
        const compact = page.getByRole('button', { name: 'Save', exact: true });
        await expect(compact).toHaveCSS('height', '44px');
        expect((await compact.boundingBox()).width).toBeGreaterThanOrEqual(44);
        await expect(page.locator('#storybook-root .ui-icon[data-size="button"]')).toHaveCSS('width', '18px');

        await page.goto('/iframe.html?id=ui-dropdown--default&viewMode=story');
        await page.getByRole('button', { name: 'Vacancy actions' }).tap();
        const menuItem = page.getByRole('menuitem', { name: 'Edit vacancy' });
        await expect(menuItem).toHaveCSS('min-block-size', '44px');
        expect((await menuItem.boundingBox()).width).toBeGreaterThanOrEqual(44);

        await page.setViewportSize({ width: 680, height: 844 });
        await page.goto('/iframe.html?id=ui-data-table--default&viewMode=story');
        const sort = page.getByRole('button', { name: 'Vacancy', exact: true });
        await expect(sort).toHaveCSS('min-block-size', '44px');
        expect((await sort.boundingBox()).width).toBeGreaterThanOrEqual(44);
        const header = page.getByRole('columnheader', { name: 'Vacancy' });
        expect((await header.boundingBox()).height).toBeGreaterThanOrEqual(48);
        expect((await header.boundingBox()).height).toBeLessThanOrEqual(56);
        await sort.tap();
        await expect(header).toHaveAttribute('aria-sort', 'ascending');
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
    await expect(tooltip).toHaveAttribute('data-position', /^(top|bottom|left|right)$/u);
    const bounds = await tooltip.boundingBox();
    await page.mouse.move(bounds.x + bounds.width / 2, bounds.y + bounds.height / 2, { steps: 12 });
    await expect(tooltip).toBeVisible();
    await page.keyboard.press('Escape');
    await expect(tooltip).toBeHidden();

    await page.mouse.move(0, 0);
    await page.evaluate(() => { document.documentElement.dir = 'rtl'; });
    await trigger.focus();
    await expect(tooltip).toBeVisible();
    await expect(tooltip).toHaveAttribute('data-position', /^(top|bottom|left|right)$/u);
    const rtlAnchor = await trigger.boundingBox();
    const rtlTooltip = await tooltip.boundingBox();
    const centered = rtlAnchor.x + (rtlAnchor.width - rtlTooltip.width) / 2;
    const viewportRight = await page.evaluate(() => document.documentElement.getBoundingClientRect().right);
    expect(rtlTooltip.x).toBeCloseTo(Math.min(Math.max(8, centered), viewportRight - rtlTooltip.width - 8), 0);
    await page.keyboard.press('Escape');
    await expect(tooltip).toBeHidden();
    await expect(trigger).toBeFocused();
});

test('native form fields keep their input behavior with native checks and decorative select icons', async ({ page }) => {
    await page.goto('/iframe.html?id=forms-formcheckbox--default&viewMode=story');
    const choice = page.getByRole('checkbox');
    await choice.focus();
    await page.keyboard.press('Space');
    await expect(choice).toBeChecked();
    await expect(choice).toHaveCSS('appearance', 'auto');
    await expect(choice).toHaveCSS('background-image', 'none');

    await page.goto('/iframe.html?id=forms-formselect--default&viewMode=story');
    const select = page.getByRole('combobox', { name: /Work format/ });
    await expect(page.locator('svg.form-select-indicator')).toHaveAttribute('aria-hidden', 'true');
    await expect(page.locator('svg.form-select-indicator')).toHaveCSS('pointer-events', 'none');
    await select.focus();
    await expect(select).toBeFocused();
    await select.selectOption('hybrid');
    await expect(select).toHaveValue('hybrid');
});
