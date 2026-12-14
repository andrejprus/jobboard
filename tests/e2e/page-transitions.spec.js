import { expect, test } from '@playwright/test';
import { matchesPage } from './page-address';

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
        const content = slug === 'privacy' ? '.policy-contents' : '.faq-accordion .ui-accordion-label';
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
    const input = page.locator('.job-search-hero').locator('input[name="q"]');
    await expect(results).toBeVisible();
    await expect(results).not.toHaveAttribute('aria-busy', 'true');
    const before = await results.getAttribute('data-content-arrival');
    await input.fill('Platform Engineer');
    await expect(page).toHaveURL(matchesPage(({ searchParams }) => searchParams.get('q') === 'Platform Engineer'));
    await expect.poll(() => results.getAttribute('data-content-arrival')).not.toBe(before);
    await expect(results).toHaveCSS('animation-name', /ui-content-arrival-[ab]/);
    await expect(input).toBeFocused();
    await expect(page.getByTestId('site-header')).toHaveCSS('animation-name', 'none');
    await page.emulateMedia({ reducedMotion: 'reduce' });
    await expect(results).toHaveCSS('animation-name', 'none');
});

test('the progress bar covers the first content request and only the page fades out', async ({ page }) => {
    const gate = Promise.withResolvers();
    const requested = Promise.withResolvers();
    await page.route('**/api/v1/public/content/terms*', async route => {
        requested.resolve();
        await gate.promise;
        await route.continue();
    });
    await page.goto('/privacy');
    const main = page.locator('main#main');
    const bar = page.locator('.ui-navigation-progress');
    await expect(main.locator('h1')).toHaveText('Privacy policy');
    await expect(bar).toHaveCount(0);
    await page.evaluate(() => {
        window.departures = [];
        document.addEventListener('animationstart', event => {
            if (event.animationName === 'ui-page-leave') window.departures.push([event.target.id, location.pathname]);
        });
    });
    try {
        await main.locator('.policy-directory a[href="/terms"]').click();
        await requested.promise;
        await expect(bar).toHaveAttribute('data-state', 'loading');
        await expect(bar).toHaveCSS('position', 'fixed');
        await expect(bar).toHaveCSS('top', '0px');
        await expect(bar).toHaveCSS('pointer-events', 'none');
        await expect(bar.getByRole('progressbar')).toHaveAccessibleName(/\S/);
        expect(await page.evaluate(() => window.departures)).toEqual([['main', '/privacy']]);
        await expect(main).toHaveCSS('animation-name', 'ui-page-arrival-a');
        await expect(main).toHaveCSS('opacity', '1');
        await expect(bar).toHaveAttribute('data-state', 'loading');
    } finally {
        gate.resolve();
    }
    await expect(main.locator('h1')).toContainText('terms of use');
    await expect(bar).toHaveCount(0);
});

test('hover has a short delay, keyboard focus and reduced motion stay immediate', async ({ page }) => {
    await page.goto('/privacy');
    const link = page.locator('main#main .policy-directory a[href="/terms"]');
    await expect(link).toBeVisible();
    test.skip(!await page.evaluate(() => matchMedia('(hover: hover) and (pointer: fine)').matches), 'Requires a mouse');
    await link.hover();
    await expect(link).toHaveCSS('transition-delay', '0.08s');
    await expect(link).toHaveCSS('transition-duration', '0.26s');
    await page.mouse.move(0, 0);
    await expect(link).toHaveCSS('transition-delay', '0s');
    await page.keyboard.press('Tab');
    await link.focus();
    await expect(link).toBeFocused();
    await expect(link).toHaveCSS('transition-delay', '0s');
    await page.emulateMedia({ reducedMotion: 'reduce' });
    await link.hover();
    await expect(link).toHaveCSS('transition-delay', '0s');
});

test('a second link during fade and a failed page request both release the progress bar', async ({ page }) => {
    await page.goto('/privacy');
    const main = page.locator('main#main');
    const pending = page.locator('.ui-navigation-progress, [data-page-leaving]');
    const terms = main.locator('.policy-directory a[href="/terms"]');
    await expect(terms).toBeVisible();
    await page.evaluate(() => {
        document.addEventListener('animationstart', function supersede(event) {
            if (event.animationName !== 'ui-page-leave') return;
            document.removeEventListener('animationstart', supersede);
            document.querySelector('header a[href="/about"]').click();
        });
    });
    await terms.click();
    await expect(page).toHaveURL(({ pathname }) => pathname === '/about');
    await expect(pending).toHaveCount(0);
    await expect(main).toHaveCSS('opacity', '1');

    await page.locator('a[href="/privacy"]:visible').first().click();
    await expect(terms).toBeVisible();
    await expect(pending).toHaveCount(0);
    await page.route('**/api/v1/public/content/terms*', route => route.abort('failed'));
    const failed = page.waitForEvent('requestfailed', request => new URL(request.url()).pathname === '/api/v1/public/content/terms');
    await terms.click();
    await failed;
    await expect(page).toHaveURL(({ pathname }) => pathname === '/terms');
    await expect(pending).toHaveCount(0);
    await expect(main).toHaveCSS('opacity', '1');
});

test('enabling registration keeps the label legible and only hover blends the primary fill', async ({ page }) => {
    await page.addInitScript(() => {
        window.buttonTransitions = [];
        document.addEventListener('transitionrun', event => {
            if (event.target.matches('button.ui-button[type="submit"]')) window.buttonTransitions.push(event.propertyName);
        });
    });
    for (const role of ['candidate', 'employer']) {
        await page.mouse.move(0, 0);
        await page.goto('/register/' + role);
        const submit = page.locator('main#main button.ui-button[type="submit"]');
        await expect(submit).toBeEnabled();
        await submit.scrollIntoViewIfNeeded();
        await expect(submit).toHaveCSS('color', 'rgb(255, 255, 255)');
        await expect(submit).toHaveCSS('background-color', 'rgb(37, 99, 235)');
        if (!await page.evaluate(() => matchMedia('(hover: hover) and (pointer: fine)').matches)) continue;
        await submit.hover();
        await expect(submit).toHaveCSS('background-color', 'rgb(29, 78, 216)');
        const properties = await page.evaluate(() => window.buttonTransitions);
        expect(properties).toContain('--ui-button-fill');
        expect(properties).not.toContain('color');
        expect(properties).not.toContain('background-color');
    }
});
