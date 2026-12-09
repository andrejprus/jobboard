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
