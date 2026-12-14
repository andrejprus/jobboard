import AxeBuilder from '@axe-core/playwright';
import { expect, test } from '@playwright/test';
import { signIn, expectPageReadyForContrast } from './helpers';

const tags = ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22a', 'wcag22aa'];

async function scan(page, label) {
    await page.evaluate(() => document.fonts.ready);
    await expectPageReadyForContrast(page);
    const { violations } = await new AxeBuilder({ page }).withTags(tags).analyze();
    expect.soft(violations.map(({ id, nodes }) => ({
        id,
        nodes: nodes.map(({ target, failureSummary }) => ({ target, failureSummary })),
    })), label).toEqual([]);
}

const routes = {
    public: ['/', '/jobs', '/companies', '/about', '/contact', '/faq', '/mobile-app', '/changelog', '/login', '/register/candidate', '/register/employer', '/forgot-password', '/does-not-exist'],
    seeker: ['/candidate', '/candidate/profile', '/candidate/applications', '/candidate/resumes', '/candidate/interviews', '/candidate/messages', '/candidate/preferences', '/candidate/settings', '/candidate/notifications', '/candidate/saved-searches'],
    employer: ['/employer', '/employer/jobs', '/employer/jobs/new', '/employer/candidate-search', '/employer/pipeline', '/employer/calendar', '/employer/messages', '/employer/reports', '/employer/analytics', '/employer/team'],
    admin: ['/admin', '/admin/users', '/admin/companies', '/admin/geography', '/admin/content', '/admin/faq', '/admin/languages', '/admin/translations', '/admin/monitoring', '/admin/settings', '/admin/themes', '/admin/platform-quality'],
};

for (const [account, paths] of Object.entries(routes)) {
    test(`WCAG rules on ${account} routes`, async ({ page }) => {
        test.setTimeout(150_000);
        if (account !== 'public') await signIn(page, account, paths[0]);
        for (const path of paths) {
            await test.step(path, async () => {
                await page.goto(path);
                const main = page.getByRole('main');
                await expect(main).toBeVisible();
                await expect(page.getByTestId('startup-skeleton')).toHaveCount(0);
                expect.soft(new URL(page.url()).pathname, path).toBe(path);
                await expect.soft(main.getByRole('heading', { level: 1 }), path).toHaveCount(1, { timeout: 3500 });
                if (path === '/admin/themes') await expect(main.getByRole('region', { name: 'Publication history' })).toBeVisible();
                if (path === '/admin/platform-quality') await expect(main.getByRole('region', { name: 'System datasets' })).toBeVisible();
                await scan(page, path);
            });
        }
    });
}

test('published job and company details expose the same WCAG structure on a phone', async ({ page }) => {
    const response = await page.request.get('/api/v1/public/jobs?q=Platform%20Engineer%20E2E');
    expect(response.ok()).toBe(true);
    const { data: [job] } = await response.json();
    await page.setViewportSize({ width: 390, height: 840 });
    await page.goto('/jobs/' + job.slug);
    await expect(page.getByRole('heading', { name: job.title, level: 1 })).toBeVisible();
    await scan(page, 'job details');
    const company = await page.request.get('/api/v1/public/companies');
    expect(company.ok()).toBe(true);
    const { data: [first] } = await company.json();
    await page.goto('/companies/' + first.slug);
    await expect(page.getByRole('main').getByRole('heading', { level: 1 })).toBeVisible();
    await scan(page, 'company details');
});

test('open mobile overlays satisfy the WCAG rules in their active state', async ({ page }) => {
    await page.setViewportSize({ width: 320, height: 700 });
    await page.goto('/');
    await page.getByRole('button', { name: 'Open main menu' }).click();
    await expect(page.getByRole('dialog')).toBeVisible();
    await scan(page, 'mobile navigation');
    await page.keyboard.press('Escape');
    await page.goto('/jobs?advanced=1');
    await expect(page.getByRole('dialog')).toBeVisible();
    await scan(page, 'job filters');
});
