import AxeBuilder from '@axe-core/playwright';
import { expect, test } from '@playwright/test';
import { registerCandidate, signIn, horizontalOverflow, selectInterfaceLanguage, expectPageReadyForContrast } from './helpers';
import { pageAddress } from './page-address';

test('a vacancy presents its sections, related vacancies and mobile actions', async ({ browserName, context, page }) => {
    const nativeClipboard = browserName === 'chromium';
    if (nativeClipboard) await context.grantPermissions(['clipboard-read', 'clipboard-write']);
    await page.addInitScript((useNativeClipboard) => {
        Object.defineProperty(navigator, 'share', { configurable: true, value: undefined });
        if (useNativeClipboard) return;
        let copied = '';
        Object.defineProperty(navigator, 'clipboard', {
            configurable: true,
            value: { writeText: async (value) => { copied = value; }, readText: async () => copied },
        });
    }, nativeClipboard);
    await page.setViewportSize({ width: 390, height: 844 });
    const answer = await page.request.get('/api/v1/public/jobs?q=Platform+Engineer+E2E');
    expect(answer.ok()).toBe(true);
    const { data: [job] } = await answer.json();
    const path = '/jobs/' + job.slug;
    await registerCandidate(page, `vacancy-detail-${browserName}@example.test`);
    await page.goto(path);

    // The active fixture has an available employer, a workplace and a real application flow.
    await expect(page.locator('meta[name=robots][content*="noindex"]')).toHaveCount(0);
    const posting = await page.locator('head script[type="application/ld+json"]').evaluateAll((scripts) =>
        scripts.map(({ textContent }) => JSON.parse(textContent)).find(data => data['@type'] === 'JobPosting'));
    expect(posting).toMatchObject({ title: job.title, url: new URL(path, page.url()).href });

    const breadcrumbs = page.getByRole('navigation', { name: 'Vacancy navigation' });
    await expect(breadcrumbs.getByText(job.title)).toHaveAttribute('aria-current', 'page');
    await expect(breadcrumbs.getByRole('link', { name: job.category })).toHaveAttribute('href', `/job-categories/categories/${job.category_id}`);
    await expect(breadcrumbs.getByRole('link', { name: 'Platform infrastructure' })).toHaveAttribute('href', /\/job-categories\/subcategories\/\d+$/);
    await expect(page.getByTestId('job-detail-header').getByText('Vilnius, Lithuania')).toBeVisible();
    await expect(page.getByTestId('job-detail-header').getByText('Verified company', { exact: true })).toBeVisible();
    await expect(page.getByRole('heading', { name: 'Responsibilities' })).toBeVisible();
    await expect(page.getByText('Commercial PHP experience.', { exact: true })).toBeVisible();
    await expect(page.getByTestId('job-benefits').getByText('Professional development budget')).toBeVisible();
    await expect(page.getByText('Meet the team and review a practical task.', { exact: true })).toBeVisible();
    await expect(page.getByRole('listitem').getByText('Laravel', { exact: true })).toBeVisible();
    await expect(page.getByRole('heading', { name: 'Salary and compensation' })).toBeVisible();
    await expect(page.getByRole('heading', { name: 'Work schedule' })).toBeVisible();
    await expect(page.getByRole('heading', { name: 'Work format' })).toBeVisible();
    await expect(page.getByText('Monday to Friday')).toBeVisible();
    await expect(page.getByText('C1', { exact: true })).toBeVisible();
    await expect(page.getByRole('link', { name: 'hiring@example.test' })).toBeVisible();
    const recommendations = page.waitForResponse((response) => response.url().endsWith(`/jobs/${job.slug}/similar`));
    await page.getByTestId('job-related-anchor').evaluate((element) => element.scrollIntoView());
    expect((await recommendations).ok()).toBe(true);
    await expect(page.getByRole('heading', { name: 'Similar vacancies' })).toBeVisible();

    const application = page.getByTestId('apply-panel');
    const description = page.getByRole('heading', { name: 'Job description', exact: true });
    expect((await application.boundingBox()).y).toBeLessThan((await description.boundingBox()).y);
    await page.getByRole('heading', { name: 'Work schedule' }).scrollIntoViewIfNeeded();
    const sticky = page.getByTestId('job-mobile-apply');
    await expect(sticky.getByTestId('job-mobile-application')).toBeVisible();
    expect((await sticky.boundingBox()).y).toBeLessThan(844);
    const dockFavorite = sticky.getByTestId('job-mobile-favorite');
    await expect(dockFavorite).toBeEnabled();
    const previousDockState = await dockFavorite.getAttribute('aria-pressed');
    await dockFavorite.click();
    await expect(dockFavorite).toHaveAttribute('aria-pressed', previousDockState === 'true' ? 'false' : 'true');
    await dockFavorite.click();
    await expect(dockFavorite).toHaveAttribute('aria-pressed', previousDockState);
    await sticky.getByTestId('job-mobile-application').click();
    const applicationDialog = page.getByRole('dialog', { name: 'Apply for this job' });
    await expect(applicationDialog.getByRole('heading', { level: 3 })).toBeFocused();
    await expect(sticky).toBeHidden();
    await page.keyboard.press('Escape');
    await expect(applicationDialog).toBeHidden();
    await expect(page.getByTestId('apply-panel')).toBeFocused();

    await page.getByTestId('job-copy-link').click();
    await expect.poll(() => page.evaluate(() => navigator.clipboard.readText())).toBe(new URL(path, page.url()).href);
    await expect(page.getByText('Link copied.', { exact: true })).toBeVisible();
    const shareTrigger = page.getByTestId('job-share');
    await shareTrigger.press('Enter');
    const share = page.getByRole('dialog', { name: 'Share' });
    const shareLink = share.getByLabel('Vacancy link');
    await expect(shareLink).toHaveValue(new URL(path, page.url()).href);
    await expect(shareLink).toBeFocused();
    await page.keyboard.press('Escape');
    await expect(share).toBeHidden();
    await expect(shareTrigger).toBeFocused();

    const favorite = page.getByTestId('job-detail-favorite');
    await expect(favorite).toBeEnabled();
    const previous = await favorite.getAttribute('aria-pressed');
    await favorite.click();
    await expect(favorite).toHaveAttribute('aria-pressed', previous === 'true' ? 'false' : 'true');
    await favorite.click();
    await expect(favorite).toHaveAttribute('aria-pressed', previous);

    const report = page.locator('#report');
    await report.getByText('Report vacancy', { exact: true }).click();
    await report.getByLabel('Reason').selectOption('misleading');
    await report.getByLabel('Details').fill('Review the advertised responsibilities.');
    const sent = page.waitForResponse((response) =>
        response.url().endsWith('/api/v1/candidate/reports') && response.request().method() === 'POST');
    await report.getByRole('button', { name: 'Send report' }).click();
    expect((await sent).status()).toBe(201);
    await expect(report.getByRole('status')).toBeVisible();

    expect(await horizontalOverflow(page)).toBe(0);
    await page.setViewportSize({ width: 1440, height: 900 });
    await expect(sticky).toBeHidden();
    await expect(page.getByTestId('job-detail-sidebar').getByRole('heading', { name: 'Vacancy overview' })).toBeVisible();
});

test('the signed-in vacancy page passes the desktop accessibility audit', async ({ page }) => {
    await page.setViewportSize({ width: 1440, height: 900 });
    const response = await page.request.get('/api/v1/public/jobs?q=Platform+Engineer+E2E');
    expect(response.ok()).toBe(true);
    const { data: [job] } = await response.json();
    await signIn(page, 'seeker', `/jobs/${job.slug}`);
    await expect(page.getByTestId('job-detail-header')).toBeVisible();
    await expect(page.getByRole('heading', { name: 'Work schedule' })).toBeVisible();
    await expectPageReadyForContrast(page);
    const accessibility = await new AxeBuilder({ page }).include('main')
        .withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa']).analyze();
    expect(accessibility.violations).toEqual([]);
});

test('a vacancy deep link focuses the sign-in action for a report on a narrow screen', async ({ page }) => {
    await page.setViewportSize({ width: 320, height: 800 });
    const answer = await page.request.get('/api/v1/public/jobs?q=Platform+Engineer+E2E');
    expect(answer.ok()).toBe(true);
    const { data: [job] } = await answer.json();
    const path = '/jobs/' + job.slug + '?action=report';
    await page.route('**/api/v1/config/pages/job-details', async (route) => {
        await new Promise((resolve) => setTimeout(resolve, 200));
        await route.continue();
    });
    await page.goto(path);
    const report = page.getByRole('link', { name: 'Report vacancy', exact: true });
    await expect(report).toBeFocused();
    const link = pageAddress(await report.getAttribute('href'), page.url());
    expect(link.searchParams.get('redirect')).toBe(path);
    await expect(page.getByTestId('guest').getByRole('link', { name: 'Register', exact: true })).toBeVisible();
    await expect(page.getByTestId('job-mobile-apply')).toBeHidden();
    expect(await horizontalOverflow(page)).toBe(0);
});

test('a vacancy with a legacy work format follows the selected locale', async ({ page }) => {
    const response = await page.request.get('/api/v1/public/jobs?q=Platform+Engineer+E2E');
    const { data: [job] } = await response.json();
    const path = `/jobs/${job.slug}`;
    const apiPath = '/api' + path;
    const vacancy = await page.request.get(apiPath);
    expect(vacancy.ok()).toBe(true);
    const payload = await vacancy.json();
    payload.data.type = 'Remote';
    delete payload.data.form.work_format;
    await page.route(url => url.pathname === apiPath, route => route.fulfill({ json: payload }));
    await page.goto(path);
    const header = page.getByTestId('job-detail-header');
    await expect(header.getByText('Remote', { exact: true })).toBeVisible();
    await selectInterfaceLanguage(page.getByTestId('interface-language'), 'lt');
    await expect(page.locator('html')).toHaveAttribute('lang', 'lt');
    await expect(header.getByText('Nuotolinis darbas', { exact: true })).toBeVisible({ timeout: 5000 });
    await expect(page).toHaveURL(new RegExp(`${path}$`));
});

test('vacancy actions stay before the description on small screens and the sidebar sticks only when it fits', async ({ page }, testInfo) => {
    const errors = [];
    page.on('pageerror', (error) => errors.push(error.message));
    const response = await page.request.get('/api/v1/public/jobs?q=Platform+Engineer+E2E');
    const { data: [job] } = await response.json();
    await page.goto('/jobs/' + job.slug);
    await expect(page).toHaveTitle(new RegExp(job.title));
    await expect(page.getByRole('heading', { name: job.title, exact: true })).toBeVisible();
    const sidebar = page.getByTestId('job-detail-sidebar');
    const text = page.getByRole('heading', { name: 'Job description', exact: true });

    const sizes = [
        [320, 568], [360, 800], [375, 900], [390, 844], [414, 900], [430, 932], [480, 900],
        [640, 900], [768, 1024], [1024, 768], [1280, 800], [1440, 900], [1920, 1080], [2560, 1440],
    ];
    for (const [width, height] of sizes) {
        await page.setViewportSize({ width, height });
        await expect.poll(() => horizontalOverflow(page)).toBe(0);
        const side = await sidebar.boundingBox();
        const article = await text.boundingBox();
        if (width < 1024) expect(side.y).toBeLessThan(article.y);
        if ([390, 768, 1440].includes(width)) {
            const name = `vacancy-${width}x${height}.png`;
            const path = testInfo.outputPath(name);
            await page.screenshot({ path, animations: 'disabled' });
            await testInfo.attach(name, { path, contentType: 'image/png' });
        }
    }

    await page.setViewportSize({ width: 1440, height: 900 });
    await expect(sidebar).toHaveCSS('position', 'sticky');
    await page.setViewportSize({ width: 1440, height: 420 });
    await expect(sidebar).toHaveCSS('position', 'static');
    expect(errors).toEqual([]);
});
