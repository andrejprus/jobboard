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
        const [mainBox, sectionBox] = await Promise.all([main.boundingBox(), pageSection.boundingBox()]);
        expect(Math.abs((mainBox.x + mainBox.width) - (sectionBox.x + sectionBox.width))).toBeLessThanOrEqual(1);
        expect(await horizontalOverflow(page)).toBe(0);
    }

    await expect(main.getByText('Current session', { exact: true })).toBeVisible();
    expect(await main.locator('svg.ui-icon').count()).toBeGreaterThan(0);
});
