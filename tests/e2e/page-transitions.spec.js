import { expect, test } from '@playwright/test';

test.use({ serviceWorkers: 'block', colorScheme: 'dark', reducedMotion: 'no-preference' });

test('the first document and Vue use the same light palette with dark system preferences', async ({ browser, baseURL }) => {
    for (const javaScriptEnabled of [false, true]) {
        const page = await browser.newPage({ baseURL, javaScriptEnabled, colorScheme: 'dark', serviceWorkers: 'block' });
        try {
            await page.goto('/register');
            const main = page.locator(javaScriptEnabled ? 'main#main' : 'main#portal-page-content');
            await expect(main.locator('h1')).toBeVisible();
            await expect(page.locator('meta[name="color-scheme"]')).toHaveAttribute('content', 'only light');
            await expect(page.locator('html')).toHaveAttribute('data-theme', 'light');
            await expect(page.locator('html')).toHaveCSS('color-scheme', 'light only');
            await expect(page.locator('body')).toHaveCSS('background-color', 'rgb(248, 250, 252)');
        } finally {
            await page.close();
        }
    }
});

for (const slug of ['privacy', 'faq']) {
    test('direct /' + slug + ' reuses the server projection without duplicate API requests', async ({ page }) => {
        const requests = [];
        page.on('request', request => {
            const path = new URL(request.url()).pathname;
            if (path.startsWith('/api/')) requests.push(path);
        });
        await page.goto('/' + slug + '?lang=lt');
        await expect(page.getByTestId('site-header')).toBeVisible();
        const content = slug === 'privacy' ? '.policy-contents' : '.faq-accordion__title';
        await expect(page.locator('main#main ' + content).first()).toBeVisible();
        await expect(page.locator('#initial-publication, #public-settings')).toHaveCount(0);
        expect(requests).toEqual([]);
    });
}

test('document changes fade just the main content, preserve the shell and respect reduced motion', async ({ page }) => {
    await page.addInitScript(() => {
        window.arrivals = [];
        document.addEventListener('animationstart', event => {
            if (event.animationName.startsWith('ui-page-arrival-')) {
                window.arrivals.push([event.target.id, event.animationName]);
            }
        });
    });
    await page.goto('/privacy');
    const main = page.locator('main#main');
    const heading = main.locator('h1#legal-document-title');
    await expect(heading).toHaveText('Privacy policy');
    const header = await page.getByTestId('site-header').elementHandle();
    const arrivals = () => page.evaluate(() => window.arrivals);
    expect(await arrivals()).toEqual([]);
    const terms = main.locator('.policy-directory a[href="/terms"]');
    const request = page.waitForResponse(response => new URL(response.url()).pathname === '/api/v1/public/content/terms');
    await terms.press('Enter');
    expect((await request).ok()).toBe(true);
    await expect(heading).toContainText('terms of use');
    await expect.poll(arrivals).toEqual([['main', 'ui-page-arrival-a']]);
    await page.goBack();
    await expect(heading).toHaveText('Privacy policy');
    await expect.poll(arrivals).toEqual([['main', 'ui-page-arrival-a'], ['main', 'ui-page-arrival-b']]);
    await page.emulateMedia({ reducedMotion: 'reduce' });
    await terms.click();
    await expect(heading).toContainText('terms of use');
    await expect(main).toHaveCSS('animation-name', 'none');
    expect(await arrivals()).toHaveLength(2);
    expect(await header.evaluate(node => node.isConnected)).toBe(true);
});

test('the first HTML fades in and a search refresh animates just the result area', async ({ browser, page }) => {
    const first = await browser.newPage({ javaScriptEnabled: false, reducedMotion: 'no-preference' });
    try {
        await first.goto('/changelog');
        await expect(first.getByRole('main')).toHaveCSS('animation-name', 'ui-panel-arrival');
        await first.emulateMedia({ reducedMotion: 'reduce' });
        await expect(first.getByRole('main')).toHaveCSS('animation-name', 'none');
    } finally {
        await first.close();
    }
    await page.emulateMedia({ reducedMotion: 'no-preference' });
    await page.goto('/jobs?lang=en');
    const results = page.locator('.job-search-results');
    const input = page.locator('.job-search-hero').getByRole('searchbox');
    await expect(results).toBeVisible();
    await expect(results).not.toHaveAttribute('aria-busy', 'true');
    const before = await results.getAttribute('data-content-arrival');
    await input.fill('Platform Engineer');
    await expect(page).toHaveURL(({ searchParams }) => searchParams.get('q') === 'Platform Engineer');
    await expect.poll(() => results.getAttribute('data-content-arrival')).not.toBe(before);
    await expect(results).toHaveCSS('animation-name', /ui-content-arrival-[ab]/);
    await expect(input).toBeFocused();
    await expect(page.getByTestId('site-header')).toHaveCSS('animation-name', 'none');
    await page.emulateMedia({ reducedMotion: 'reduce' });
    await expect(results).toHaveCSS('animation-name', 'none');
});
