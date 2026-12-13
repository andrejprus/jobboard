import { expect, test } from '@playwright/test';
import { publishFixtureVacancy } from './employer-helpers';
import { signIn } from './helpers';

test('server navigation stays available until Vue can render sign-in', async ({ page }) => {
    const startup = Promise.withResolvers();
    await page.route(/\/build\/assets\/app-[^/]+\.js$/, async (route) => {
        await startup.promise;
        await route.continue();
    });
    await page.goto('/login', { waitUntil: 'commit' });
    try {
        const content = page.locator('#portal-page-content');
        await expect(content.getByRole('heading', { level: 1 })).toContainText('Sign in');
        await expect(content.getByRole('link', { name: 'Forgot password?' })).toHaveAttribute('href', '/forgot-password');
    } finally {
        startup.resolve();
    }
    await expect(page.getByLabel('Email address')).toBeVisible();
    await expect(page.getByTestId('startup-skeleton')).toHaveCount(0);
});

test('a failed route chunk leaves an actionable startup error', async ({ page }) => {
    const chunk = /\/build\/assets\/JobIndex-[^/]+\.js$/;
    await page.route(chunk, (route) => route.abort());
    await page.goto('/jobs');
    await expect(page.getByRole('alert')).toContainText('The page could not be opened.');
    await expect(page.getByTestId('startup-skeleton')).toBeHidden();
    await page.unroute(chunk);
    await page.getByRole('link', { name: 'Retry', exact: true }).click();
    await expect(page.getByRole('searchbox', { name: 'Profession or skill' })).toBeVisible();
});

test('the employer table keeps rows on a failed refresh and clears them after a permission refusal', async ({ page }) => {
    const title = 'Table state verification ' + crypto.randomUUID();
    await signIn(page, 'employer', '/employer/jobs');
    await publishFixtureVacancy(page, title);
    const request = Promise.withResolvers();
    let status = 200;
    await page.route((url) => url.pathname === '/api/v1/employer/jobs' && url.searchParams.get('view') === 'management', async (route) => {
        await request.promise;
        if (status === 200) return route.continue();
        return route.fulfill({ status, json: { message: status === 503 ? 'Temporarily unavailable' : 'Access denied' } });
    });

    await page.goto('/employer/jobs');
    const table = page.getByTestId('data-table');
    const row = table.getByRole('row').filter({ hasText: title });
    try {
        const skeletons = table.getByTestId('table-skeleton');
        await expect(skeletons).toHaveCount(4);
        const columns = await table.getByRole('columnheader').count();
        await expect(skeletons.first().locator('td')).toHaveCount(columns);
    } finally {
        request.resolve();
    }
    await expect(row).toBeVisible();

    status = 503;
    await page.getByRole('button', { name: 'Refresh', exact: true }).click();
    await expect(table.locator('[data-state="stale"]')).toContainText('Showing previously loaded data');
    await expect(row).toBeVisible();
    await expect(row.getByRole('button', { name: /Actions for/ })).toBeDisabled();

    status = 403;
    await table.getByTestId('state-action').click();
    await expect(table.locator('[data-state="forbidden"]')).toContainText('Access denied');
    await expect(row).toHaveCount(0);
    await expect(table.getByTestId('state-action')).toHaveCount(0);
});

test('a company missing from the API displays a not-found state', async ({ page, request }) => {
    const response = await request.get('/api/v1/public/companies');
    const { data: [company] } = await response.json();
    await page.route((url) => url.pathname === `/api/v1/public/companies/${company.slug}`, (route) =>
        route.fulfill({ status: 404, json: { message: 'Company unavailable' } }));
    await page.goto(`/companies/${company.slug}`);
    await expect(page.locator('[data-state="not-found"]')).toContainText('Company unavailable');
    await expect(page.getByTestId('state-action')).toHaveCount(0);
});

test('a related job failure leaves the vacancy available and can be retried on its own', async ({ page, request }) => {
    const response = await request.get('/api/v1/public/jobs');
    const { data: [job] } = await response.json();
    const endpoint = `/api/v1/public/jobs/${job.slug}/similar`;
    let failed = true;
    await page.route((url) => url.pathname === endpoint, (route) => failed
        ? route.fulfill({ status: 503, json: { message: 'Recommendations unavailable' } })
        : route.continue());
    await page.goto(`/jobs/${job.slug}`);
    await page.getByTestId('job-related-anchor').evaluate((element) => element.scrollIntoView());
    const notice = page.locator('[data-state="partial"]');
    await expect(notice).toBeVisible();
    await expect(page.getByRole('heading', { level: 1, name: job.title })).toBeVisible();
    failed = false;
    const retry = page.waitForResponse((response) => new URL(response.url()).pathname === endpoint);
    await notice.getByTestId('state-action').click();
    expect((await retry).ok()).toBe(true);
    await expect(notice).toHaveCount(0);
});
