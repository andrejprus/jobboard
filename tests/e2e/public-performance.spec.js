import { expect, test } from '@playwright/test';

test('live job search coalesces input and cancels a stale HTTP request', async ({ page }) => {
    const isSearch = (request, q) => {
        const url = new URL(request.url());
        return url.pathname === '/api/jobs' && url.searchParams.get('q') === q;
    };
    const queries = [];
    let releaseSlow;
    const slow = new Promise((resolve) => { releaseSlow = resolve; });
    await page.route(/\/api\/jobs\?/u, async (route) => {
        const term = new URL(route.request().url()).searchParams.get('q');
        if (term) queries.push(term);
        if (term === 'Delayed fixture query') await slow;
        await route.continue().catch(() => undefined);
    });

    try {
        await page.goto('/jobs');
        const search = page.locator('input[name="q"]').first();
        const started = page.waitForRequest((request) => isSearch(request, 'Delayed fixture query'));
        await search.fill('Del');
        await search.fill('Delayed fixture query');
        await started;

        const cancelled = page.waitForEvent('requestfailed', { predicate: (request) => isSearch(request, 'Delayed fixture query') });
        const response = page.waitForResponse((response) => isSearch(response.request(), 'Platform Engineer E2E'));
        await search.fill('Plat');
        await search.fill('Platform Engineer E2E');
        expect((await response).ok()).toBe(true);
        await cancelled;
        expect(queries).toEqual(['Delayed fixture query', 'Platform Engineer E2E']);
        await expect(page.getByTestId('job-card').first()).toContainText('Platform Engineer E2E');
    } finally {
        releaseSlow();
    }
});
