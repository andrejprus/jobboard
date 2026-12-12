import { expect, test } from '@playwright/test';
import { horizontalOverflow, signIn } from './helpers';

test('candidate search uses the available right edge without horizontal overflow', async ({ page }) => {
    await signIn(page, 'employer', '/employer/candidate-search');
    const main = page.getByRole('main');
    const search = main.locator('.candidate-search');
    await expect(search).toBeVisible();
    await expect(main.getByRole('heading', { name: 'Candidate Search', exact: true })).toBeVisible();

    for (const width of [320, 390, 768, 1024, 1440, 3440]) {
        await page.setViewportSize({ width, height: 900 });
        const [mainBox, searchBox] = await Promise.all([main.boundingBox(), search.boundingBox()]);
        expect(Math.abs((mainBox.x + mainBox.width) - (searchBox.x + searchBox.width))).toBeLessThanOrEqual(1);
        expect(await horizontalOverflow(page)).toBe(0);
    }

    await expect(main.getByRole('button', { name: 'Search Candidates', exact: true })).toBeVisible();
    await expect(main.getByRole('complementary', { name: 'Search filters' })).toBeVisible();
});
