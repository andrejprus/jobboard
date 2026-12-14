import { expect, test } from '@playwright/test';
import { signIn } from './helpers';

test.use({ serviceWorkers: 'block', viewport: { width: 320, height: 800 } });

async function expectBalancedTrail(trail, content, path) {
    await expect(content, path).toBeVisible();
    await expect.poll(async () => {
        const { top, bottom } = await trail.evaluate(nav => {
            const previous = document.querySelector('.workspace-topbar') ?? nav.closest('main');
            const edge = previous.getBoundingClientRect();
            const rect = nav.getBoundingClientRect();
            return { top: rect.top - (previous.matches('main') ? edge.top : edge.bottom), bottom: rect.bottom };
        });
        const next = await content.boundingBox();
        return next && top > 0 && Math.abs(next.y - bottom - top) <= 1;
    }, { message: path }).toBe(true);
}

for (const javaScriptEnabled of [false, true]) {
    test('balanced breadcrumb spacing in ' + (javaScriptEnabled ? 'Vue' : 'the initial HTML'), async ({ browser, baseURL }) => {
        const page = await browser.newPage({ baseURL, javaScriptEnabled, reducedMotion: 'reduce', serviceWorkers: 'block' });
        try {
            for (const [path, firstBlock] of [
                ['/', '.home-intro'],
                ['/jobs', '.job-search-hero'],
                ['/login', '.sign-in-layout'],
                ['/privacy', '.policy-banner'],
                ['/register', '.registration-intro'],
                ['/changelog', '.changelog-header'],
            ]) {
                await page.goto(path);
                const main = page.locator(javaScriptEnabled ? '#app[data-v-app] main#main' : 'main');
                const first = main.locator(javaScriptEnabled ? firstBlock : '.ui-breadcrumbs + *');
                for (const width of [320, 1440]) {
                    await page.setViewportSize({ width, height: 900 });
                    await expectBalancedTrail(main.locator('.ui-breadcrumbs'), first, path + ' at ' + width);
                }
            }
        } finally {
            await page.close();
        }
    });
}

async function expectTrail(page, path) {
    const response = await page.goto(path);
    expect(response.status(), path).toBe(200);
    const first = await page.evaluate(html => {
        const document = new DOMParser().parseFromString(html, 'text/html');
        const nodes = document.querySelectorAll('main .ui-breadcrumbs');
        const trail = nodes[0];
        return {
            count: nodes.length,
            current: trail?.querySelectorAll('[aria-current="page"]').length,
            graphics: trail && [...trail.querySelectorAll('li')].every(item => item.querySelector(':is(a, span) :is(img, svg)')),
            parents: trail && [...trail.querySelectorAll('a')].map(link => link.pathname + link.search),
            labels: trail && [...trail.querySelectorAll('li')].map(item => item.textContent.trim()),
        };
    }, await response.text());
    expect(first, path).toMatchObject({ count: 1, current: 1, graphics: true });
    const main = page.locator('#app[data-v-app] main#main');
    const trail = main.locator('nav.ui-breadcrumbs');
    await expect(trail).toHaveCount(1);
    await expect(trail).toHaveAccessibleName(/\S/);
    await expect(trail.locator('[aria-current]')).toHaveCount(1);
    await expect(trail.locator('li:last-child > span[aria-current="page"]')).toHaveText(/\S/);
    await expect.poll(() => trail.evaluate(element => [...element.querySelectorAll('li')].every(item => {
        const icon = item.querySelector(':is(a, span) :is(img, svg)');
        return icon && icon.getBoundingClientRect().width > 0 && (icon.matches('[aria-hidden="true"]') || icon.alt === '');
    }))).toBe(true);
    await expect.poll(() => trail.locator('a').evaluateAll(links => links.map(link => link.pathname + link.search)), { message: path }).toEqual(first.parents);
    await expect(trail.locator('li'), path).toHaveText(first.labels);
    expect(await trail.evaluate(element => element.scrollWidth - element.clientWidth)).toBeLessThan(2);
    return trail;
}

test('direct pages, sensitive routes and history keep one hierarchy', async ({ page }) => {
    await expectTrail(page, '/');
    for (const path of ['/about', '/jobs', '/faq', '/privacy', '/register', '/register/candidate', '/jobs-in-europe']) {
        await expectTrail(page, path);
    }
    const token = 'a'.repeat(64);
    const trail = await expectTrail(page, '/reset-password/' + token + '?email=private%40example.invalid');
    await expect(trail).not.toContainText(token);
    await expect(trail).not.toContainText('private');
    const login = trail.locator('a[href="/login"]');
    await login.press('Enter');
    await expect(page).toHaveURL(/\/login$/);
    await expect(trail.locator('li')).toHaveCount(2);
    await page.goBack();
    await expect(trail.locator('li')).toHaveCount(3);
    await expect(trail.locator('a')).toHaveCount(2);
});

for (const [user, paths] of [
    ['seeker', ['/candidate', '/candidate/profile', '/candidate/resumes', '/account/security']],
    ['employer', ['/employer', '/employer/jobs', '/employer/jobs/new?lang=en', '/employer/company']],
    ['admin', ['/admin', '/admin/users', '/admin/geography', '/admin/settings']],
]) {
    test(user + ' has a consistent server and Vue hierarchy', async ({ page }) => {
        await signIn(page, user, paths[0]);
        await expect(page).toHaveURL(paths[0]);
        for (const path of paths) {
            const trail = await expectTrail(page, path);
            if (await trail.evaluate(nav => nav.classList.contains('workspace-trail'))) {
                await expectBalancedTrail(trail, page.locator('main .workspace-trail ~ :visible').first(), path);
            }
        }
    });
}
