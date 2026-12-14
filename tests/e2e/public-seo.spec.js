import { expect, test } from '@playwright/test';

async function vacancy(request) {
    const response = await request.get('/api/v1/public/jobs?q=Search+Fixture+Engineer');
    expect(response.ok()).toBe(true);
    const { data } = await response.json();
    const job = data.find(({ slug }) => slug === 'seo-fixture-engineer');
    expect(job).toBeDefined();
    return job;
}

function structuredData(page) {
    return page.locator('head script[type="application/ld+json"]').evaluateAll((scripts) => scripts.map(({ textContent }) => JSON.parse(textContent)));
}

test('public pages expose their real content and links without JavaScript', async ({ browser, baseURL, request }) => {
    const job = await vacancy(request);
    const context = await browser.newContext({ baseURL, javaScriptEnabled: false });
    try {
        const page = await context.newPage();
        expect((await page.goto('/?lang=en')).status()).toBe(200);
        const serverContent = page.locator('#public-page-content');
        await expect(serverContent.getByRole('heading', { level: 1 })).toHaveText('Find your next job');
        await expect(page.locator('link[hreflang=lt]')).toHaveAttribute('href', /\/_\/lang\/lt$/);
        await expect(page.locator('meta[property="og:url"]')).toHaveAttribute('content', /\/_\/lang\/en$/);
        await serverContent.getByRole('link', { name: 'Companies', exact: true }).click();
        await expect(serverContent.getByRole('heading', { level: 1 })).toHaveText('Companies');
        await expect(serverContent.locator('a[href^="/companies/"]:not([href^="/companies/_/"])').first()).toBeVisible();

        expect((await page.goto(`/job-categories/categories/${job.category_id}?lang=en`)).status()).toBe(200);
        const categoryJob = serverContent.locator('a[href^="/jobs/"]:not([href^="/jobs/_/"])').first();
        await expect(categoryJob).toBeVisible();
        const linkedTitle = await categoryJob.innerText();
        await categoryJob.click();
        await expect(serverContent.getByRole('heading', { name: linkedTitle, exact: true })).toBeVisible();

        await page.goto('/job-locations?lang=en');
        await serverContent.getByRole('link', { name: /^Lithuania\s+Vacancies found: \d+$/u }).click();
        await expect(serverContent.getByRole('heading', { name: 'Lithuania', exact: true })).toBeVisible();
        await expect(serverContent.locator('a[href^="/job-locations/regions/"]').first()).toBeVisible();

        await page.goto(`/jobs/${job.slug}?lang=en`);
        await expect(serverContent.getByRole('heading', { name: job.title, exact: true })).toBeVisible();
        const documents = await structuredData(page);
        const posting = documents.find((document) => document['@type'] === 'JobPosting');
        const breadcrumbs = documents.flatMap((document) => document['@graph'] ?? []).find((node) => node['@type'] === 'BreadcrumbList');
        expect(posting.hiringOrganization.name).toEqual(job.company.name);
        expect(posting.url).toEqual(new URL(`/jobs/${job.slug}`, baseURL).href);
        expect(posting.description).toContain('Write semantic HTML for public services.');
        const social = new URL(await page.locator('meta[property="og:image"]').getAttribute('content'));
        expect(social.origin).toEqual(new URL(baseURL).origin);
        const socialTab = await context.newPage();
        const image = await socialTab.goto(social.href);
        expect(image.ok()).toBe(true);
        expect(image.headers()['content-type']).toContain('image/png');
        await expect(socialTab.locator('img')).toHaveJSProperty('naturalWidth', 1200);
        await expect(socialTab.locator('img')).toHaveJSProperty('naturalHeight', 630);
        await socialTab.close();
        const path = await serverContent.locator('.ui-breadcrumbs li').allTextContents();
        expect(breadcrumbs.itemListElement.map(({ name }) => name)).toEqual(path.map((name) => name.trim()));
        expect(path[0].trim()).toBe('Home');
        expect(path.at(-1).trim()).toBe(job.title);
        expect(path.join(' ')).not.toMatch(/Open vacancies|Back to jobs|Grįžti į darbo skelbimus/u);
        await expect(serverContent.getByRole('navigation', { name: 'Breadcrumbs' })).toBeVisible();
        await expect(serverContent.getByText(/Vilnius, (Lithuania|LT)/u)).toBeVisible();
        await expect(serverContent.getByRole('link', { name: 'Apply on the employer’s website' })).toHaveAttribute('href', 'https://example.test/engineering/apply');
        await expect(serverContent.getByRole('link', { name: 'Search Fixture Design Engineer' })).toHaveAttribute('href', '/jobs/seo-fixture-design-engineer/_/lang/en');
        await expect(serverContent.locator('a[href^="/job-categories/categories/"]')).toBeVisible();
        await expect(serverContent.locator('a[href^="/job-locations/cities/"]')).toBeVisible();
    } finally {
        await context.close();
    }
});

test('Vue upgrades public HTML and leaves obsolete structured data behind when it changes routes', async ({ page }) => {
    const job = await vacancy(page.request);
    await page.goto(`/jobs/${job.slug}`);
    await expect(page.getByTestId('job-detail-header')).toBeVisible();
    await expect(page.locator('#public-page-content')).toHaveCount(0);
    const original = await structuredData(page);
    const canonical = await page.locator('head link[rel=canonical]').getAttribute('href');
    expect(canonical).toContain(job.slug);
    expect(original.filter((document) => document['@type'] === 'JobPosting')).toHaveLength(1);
    expect(original.flatMap((document) => document['@graph'] ?? []).filter((node) => node['@type'] === 'BreadcrumbList')).toHaveLength(1);
    await page.getByRole('banner').getByRole('link', { name: 'Find Jobs', exact: true }).click();
    await expect(page).toHaveURL(/\/jobs$/);
    await expect(page.locator('script[type="application/ld+json"]')).toHaveCount(0);
    await expect(page.locator('head link[rel=canonical], head meta[property="og:title"]')).toHaveCount(0);
    await expect(page.locator('head meta[name=application-name]')).toHaveCount(1);
    await expect(page.locator('head link[rel=manifest]')).toHaveCount(1);
    await expect(page.locator('head #platform-theme-stylesheet')).toHaveCount(1);
    await page.goBack();
    await expect(page.getByTestId('job-detail-header')).toBeVisible();
    await expect(page.locator('head link[rel=canonical]')).toHaveAttribute('href', canonical);
    await expect.poll(() => structuredData(page)).toEqual(original);
});
