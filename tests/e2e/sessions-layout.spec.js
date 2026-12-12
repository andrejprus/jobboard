import { expect, test } from '@playwright/test';
import { horizontalOverflow, signIn } from './helpers';

test('account sessions layout fills the cabinet width on phone, tablet and desktop', async ({ page }) => {
    await signIn(page, 'seeker', '/account/sessions');
    const main = page.getByRole('main');
    const pageSection = main.getByTestId('sessions-page');
    await expect(pageSection).toBeVisible();
    await expect(main.getByRole('heading', { name: 'Browser sessions', exact: true })).toBeVisible();

    for (const width of [320, 390, 768, 1024, 1440, 3440]) {
        await page.setViewportSize({ width, height: 900 });
        // The section takes the whole content box of the layout container, inside its page gutters.
        const container = await pageSection.evaluate((element) => {
            const parent = element.parentElement;
            const { paddingLeft, paddingRight } = getComputedStyle(parent);
            return {
                left: parent.getBoundingClientRect().left + parent.clientLeft + parseFloat(paddingLeft),
                width: parent.clientWidth - parseFloat(paddingLeft) - parseFloat(paddingRight),
            };
        });
        const sectionBox = await pageSection.boundingBox();
        expect(Math.abs(sectionBox.x - container.left)).toBeLessThanOrEqual(1);
        expect(Math.abs(sectionBox.width - container.width)).toBeLessThanOrEqual(1);
        expect(await horizontalOverflow(page)).toBe(0);
    }

    await expect(main.getByText('Current session', { exact: true })).toBeVisible();
    expect(await main.locator('svg.ui-icon').count()).toBeGreaterThan(0);
});
