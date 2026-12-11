import { expect, test } from '@playwright/test';
import { signIn } from './helpers';

const widths = [320, 360, 375, 390, 414, 480, 640, 768, 1024, 1280, 1440, 1920, 2560];
const height = (width) => width < 640 ? 720 : 900;

async function fit(page, route, width) {
    await page.setViewportSize({ width, height: height(width) });
    await expect.poll(() => page.evaluate(() => {
        const { clientWidth, scrollWidth } = document.documentElement;
        const main = document.querySelector('main')?.getBoundingClientRect();
        return Math.max(scrollWidth - clientWidth, main ? Math.round(main.right - clientWidth) : 0);
    }), { message: `${route} at ${width} px`, timeout: 6000 }).toBeLessThanOrEqual(1);
}

const publicPages = ['/', '/jobs?q=Platform%20Engineer%20E2E', '/companies', '/register/candidate', '/contact'];
test('public navigation, forms and vacancy search fit every requested viewport', async ({ page }) => {
    test.setTimeout(90_000);
    for (const route of publicPages) {
        await page.goto(route);
        await expect(page.locator('main h1').first()).toBeVisible();
        if (route.startsWith('/jobs?')) await expect(page.getByRole('heading', { name: 'Platform Engineer E2E', exact: true })).toBeVisible();
        for (const width of widths) {
            await fit(page, route, width);
            if (route.startsWith('/jobs?')) {
                const wide = await page.locator('.job-search-center').evaluate((element) => element.clientWidth >= 768);
                const sidebar = page.locator('#job-search-filters');
                if (wide) await expect(sidebar).toBeVisible();
                else await expect(page.locator('.job-filter-trigger')).toBeVisible();
            }
        }
        const container = page.locator('[data-test="site-header"] [data-size="page"]');
        expect(await container.evaluate((element) => element.getBoundingClientRect().width)).toBeLessThan(2560);
    }
});

const cabinetRoutes = {
    seeker: ['/candidate', '/candidate/profile', '/candidate/applications', '/candidate/messages'],
    employer: ['/employer', '/employer/jobs', '/employer/pipeline', '/employer/calendar'],
    admin: ['/admin', '/admin/users', '/admin/geography', '/admin/themes', '/admin/platform-quality'],
};

for (const [account, routes] of Object.entries(cabinetRoutes)) {
    test(`${account} workspace fits every requested viewport`, async ({ page }) => {
        test.setTimeout(90_000);
        await signIn(page, account, routes[0]);
        for (const route of routes) {
            await page.goto(route);
            await expect(page.locator('main')).toBeVisible();
            if (route === '/employer/jobs') await expect(page.getByRole('button', { name: 'Cards', exact: true })).toBeVisible();
            if (route === '/admin/users') await expect(page.getByTestId('data-table')).toBeVisible();
            if (route === '/admin/themes') await expect(page.getByRole('region', { name: 'Publication history' })).toBeVisible();
            if (route === '/admin/platform-quality') await expect(page.getByRole('region', { name: 'System datasets' })).toBeVisible();
            for (const width of widths) {
                await fit(page, route, width);
                if (account === 'seeker') {
                    const navigation = page.getByTestId(width < 768 ? 'bottom-bar' : 'tabs');
                    await expect(navigation).toBeVisible();
                }
                if (route === '/employer/jobs') {
                    await expect(page.getByRole('button', { name: width < 640 ? 'Cards' : 'Table', exact: true })).toHaveAttribute('aria-pressed', 'true');
                }
            }
        }
    });
}
