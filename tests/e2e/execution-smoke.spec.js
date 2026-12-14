import AxeBuilder from '@axe-core/playwright';
import { expect, test } from '@playwright/test';
import { signIn, horizontalOverflow } from './helpers';

const viewports = [
    [320, 568], [360, 800], [390, 844], [430, 932], [768, 1024],
    [1024, 768], [1280, 800], [1440, 900], [1920, 1080], [2560, 1440],
];
const accounts = [
    { name: 'visitor', path: '/job-categories', heading: /categories|professions/i },
    { name: 'seeker', path: '/candidate/onboarding', heading: /^Getting started$/ },
    { name: 'employer', path: '/employer/pipeline', heading: /^Recruitment pipeline$/ },
    { name: 'admin', path: '/admin', heading: /dashboard|overview/i },
];

for (const account of accounts) {
    test('catalog and cabinet route smoke for ' + account.name, async ({ page }, testInfo) => {
        const unexpected = [];
        page.on('pageerror', (issue) => unexpected.push(issue.message));
        page.on('console', (message) => {
            if (message.type() === 'warning' && message.text().includes('[Vue warn]')) unexpected.push(message.text());
        });
        page.on('response', (response) => {
            const path = new URL(response.url()).pathname;
            if (response.status() >= 400 && (path.startsWith('/build/') || path.startsWith('/api/v1/'))) {
                unexpected.push(response.status() + ' ' + path);
            }
        });

        if (account.name === 'visitor') await page.goto(account.path);
        else await signIn(page, account.name, account.path);

        const main = page.getByRole('main');
        await expect(main.getByRole('heading', { name: account.heading, level: 1 })).toBeVisible();
        const completed = page.getByRole('progressbar', { name: 'Setup progress' });
        if (account.name === 'seeker') await expect(completed).toBeVisible();
        if (account.name === 'employer') await expect(main.getByRole('tab', { name: 'Board' })).toBeVisible();

        for (const [width, height] of viewports) {
            await page.setViewportSize({ width, height });
            await expect.poll(() => horizontalOverflow(page)).toBe(0);
            if ([320, 768, 1440].includes(width)) {
                await page.screenshot({ path: testInfo.outputPath(account.name + '-' + width + '.png') });
            }
        }
        await page.setViewportSize({ width: 320, height: 568 });
        expect((await new AxeBuilder({ page }).include('main')
            .withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa']).analyze()).violations).toEqual([]);
        expect(unexpected).toEqual([]);
    });
}

test('direct cabinet navigation preserves the authorization boundary', async ({ page }) => {
    await page.goto('/candidate/onboarding');
    await expect(page).toHaveURL('/login/redirect/candidate/onboarding');
    await signIn(page, 'seeker', '/candidate/onboarding');
    await expect(page).toHaveURL(/\/candidate\/onboarding$/);
    await page.goto('/admin/settings');
    await expect(page).toHaveURL(/\/candidate\/?$/);
    await expect(page.getByRole('main')).toBeVisible();
});
