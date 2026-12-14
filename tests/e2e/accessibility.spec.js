import AxeBuilder from '@axe-core/playwright';
import { expect, test } from '@playwright/test';
import { signIn, horizontalOverflow, expectPageReadyForContrast } from './helpers';

const wcag = ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa'];

test('display typography uses local Inter Variable across writing systems and viewport sizes', async ({ page }) => {
    await page.setViewportSize({ width: 320, height: 800 });
    await page.goto('/');
    const heading = page.locator('main h1');
    await expect(heading).toBeVisible();
    await expect(heading).toHaveCSS('font-weight', '700');
    await expect(page.locator('body')).toHaveCSS('font-size', '16px');
    await expect(page.locator('body')).toHaveCSS('font-weight', '400');
    await expect(page.locator('body')).toHaveCSS('line-height', '26.4px');
    await page.evaluate(() => document.fonts.ready);
    const initialFontBytes = await page.evaluate(() => performance.getEntriesByType('resource')
        .filter(({ name }) => new URL(name).pathname.endsWith('.woff2'))
        .reduce((total, { encodedBodySize }) => total + encodedBodySize, 0));
    expect(initialFontBytes).toBeGreaterThan(0);
    expect(initialFontBytes).toBeLessThan(160_000);
    for (const [width, minimum, maximum] of [[320, 28, 28], [390, 28, 28], [1024, 30, 31], [1440, 32, 32]]) {
        await page.setViewportSize({ width, height: 900 });
        const size = await heading.evaluate((element) => parseFloat(getComputedStyle(element).fontSize));
        expect(size).toBeGreaterThanOrEqual(minimum);
        expect(size).toBeLessThanOrEqual(maximum);
    }

    const samples = ['Portal Fixture hiring', 'ĄČĘĖĮŁŚŲŽ ășț āģīķļņ õäöü', 'Робота українською та русский язык', 'Ә Ө Ү', 'Δοκιμή ελληνικών'];
    await page.evaluate(async (samples) => {
        for (const [index, text] of samples.entries()) {
            const sample = document.createElement('p');
            sample.id = `known-glyphs-${index}`;
            sample.textContent = text;
            document.body.append(sample);
        }
        await document.fonts.load('400 16px "Inter Variable"', samples.join(' '));
    }, samples);
    const session = await page.context().newCDPSession(page);
    try {
        await session.send('DOM.enable');
        await session.send('CSS.enable');
        const { root } = await session.send('DOM.getDocument');
        for (let index = 0; index < samples.length; index += 1) {
            const { nodeId } = await session.send('DOM.querySelector', { nodeId: root.nodeId, selector: `#known-glyphs-${index}` });
            const { fonts } = await session.send('CSS.getPlatformFontsForNode', { nodeId });
            expect(fonts.length).toBeGreaterThan(0);
            if (index < 4) {
                expect(fonts.every(({ familyName, isCustomFont }) => familyName.startsWith('Inter') && isCustomFont)).toBe(true);
            }
        }
    } finally {
        await session.detach();
    }

    const fontUrls = await page.evaluate(() => performance.getEntriesByType('resource')
        .map(({ name }) => new URL(name)).filter(({ pathname }) => pathname.endsWith('.woff2'))
        .map(({ origin, pathname }) => ({ origin, pathname })));
    for (const subset of ['latin', 'latin-ext', 'cyrillic', 'cyrillic-ext', 'greek']) {
        expect(fontUrls.some(({ pathname }) => pathname.includes(`/inter-${subset}-wght-normal-`))).toBe(true);
    }
    expect(fontUrls.every(({ origin }) => origin === new URL(page.url()).origin)).toBe(true);
    expect(fontUrls.some(({ pathname }) => pathname.includes('noto-sans-arabic'))).toBe(false);
});

test('long job titles, salary ranges and contacts fit at 320 pixels', async ({ page }) => {
    await page.setViewportSize({ width: 320, height: 800 });
    const title = 'DaugiadalykiųSistemųInžinieriusIrTechnologinėsArchitektūrosKoordinatorius'.repeat(2);
    const salary = '12 345 678 901 234 567,89 €–98 765 432 109 876 543,21 €';
    const website = `https://example.com/${'professional-contact-directory'.repeat(5)}`;
    const email = `${'recruitment-contact'.repeat(3)}@example.com`;
    const phone = '+370 612 34567';
    const response = await page.request.get('/api/v1/public/jobs?search=Platform%20Engineer%20E2E');
    expect(response.ok()).toBe(true);
    const { data: [job] } = await response.json();

    await page.route(/\/api\/jobs(?:\?|$)/, async (route) => {
        const result = await route.fetch();
        const listing = await result.json();
        await route.fulfill({ response: result, json: { ...listing, data: [{ ...job, title, salary_range: salary, card: { ...job.card, salary: null } }] } });
    });
    await page.route(`**/api/jobs/${job.slug}`, async (route) => {
        const result = await route.fetch();
        const detail = await result.json();
        await route.fulfill({ response: result, json: { data: { ...detail.data, title, salary_range: salary, form: { ...detail.data.form, salary: null, contact: { email, phone } }, company: { ...detail.data.company, website } } } });
    });

    async function expectWrapped(locator) {
        await expect(locator).toBeVisible();
        await expect.poll(() => locator.evaluate(async (element) => {
            await document.fonts.ready;
            const text = document.createRange();
            text.selectNodeContents(element);
            const lines = [...text.getClientRects()].filter((rect) => rect.width > 0);
            return lines.length > 1 && lines.every(({ left, right }) => left >= 0 && right <= innerWidth);
        }), { message: 'The full text wraps into multiple lines within the viewport' }).toBe(true);
    }

    await page.goto('/jobs');
    await expectWrapped(page.getByRole('heading', { name: title, exact: true }));
    const cardSalary = page.locator('[data-test="job-salary"]').filter({ hasText: salary });
    await expectWrapped(cardSalary);
    await expect(cardSalary).toHaveCSS('font-size', '20px');
    const details = page.getByRole('link', { name: 'View Details', exact: true });
    await expect(details).toHaveAttribute('href', `/jobs/${job.slug}`);
    await details.focus();
    await expect(details).toBeFocused();
    await page.keyboard.press('Enter');
    await expectWrapped(page.getByRole('heading', { name: title, exact: true }));
    const trail = page.locator('.ui-breadcrumbs');
    await expect(trail.getByRole('link', { name: 'Home', exact: true })).toHaveAttribute('href', '/');
    await expect(trail.locator('a[href="/jobs"]')).toHaveCount(0);
    await expect(trail).not.toContainText(/Back to jobs|Grįžti į darbo skelbimus/u);
    await expect(trail.locator('[aria-current="page"]')).toHaveText(title);
    await expectWrapped(page.locator('.ui-breadcrumbs [aria-current="page"]'));
    await expectWrapped(page.locator('[data-test="job-salary"]').filter({ hasText: salary }));
    await expectWrapped(page.getByRole('link', { name: website, exact: true }));
    await expectWrapped(page.getByRole('link', { name: email, exact: true }));
    await expect(page.getByRole('link', { name: '+370 612 34567', exact: true })).toHaveAttribute('href', 'tel:+37061234567');
    expect(await horizontalOverflow(page)).toBe(0);
});

async function check(page) {
    await page.evaluate(() => document.fonts.ready);
    await expect(page.locator('html')).toHaveAttribute('data-theme', 'light');
    await expect(page.locator('body')).toHaveCSS('font-family', /^['"]?Inter Variable/);
    await expect(page.locator('body')).toHaveCSS('background-color', 'rgb(248, 250, 252)');
    const navigationIcon = page.locator('.ui-icon[data-size="navigation"]').first();
    await expect(navigationIcon).toHaveCSS('width', '20px');
    await expect(navigationIcon).toHaveCSS('height', '20px');
    await expectPageReadyForContrast(page);
    const result = await new AxeBuilder({ page }).withTags(wcag).analyze();
    expect(result.violations.map(({ id, nodes }) => ({ id, targets: nodes.map(({ target }) => target) }))).toEqual([]);
}

test('a sign-in field keeps a visible border and an independent keyboard focus ring', async ({ page }) => {
    await page.goto('/login');
    await expect(page.locator('main h1')).toHaveCSS('font-weight', '700');
    const email = page.locator('main input[type="email"]');
    const surface = email.locator('..');
    await expect(email).toBeVisible();
    await expect(surface).toHaveCSS('border-top-color', 'rgb(114, 130, 151)');
    await expect(surface).toHaveCSS('border-top-width', '1px');
    await page.locator('#password').focus();
    await page.keyboard.press('Shift+Tab');
    await expect(email).toBeFocused();
    await expect(surface).toHaveCSS('outline-style', 'solid');
    await expect(surface).toHaveCSS('outline-width', '2px');
    await expect(surface).toHaveCSS('outline-color', 'rgb(37, 99, 235)');
    await expect(email).toHaveCSS('outline-style', 'none');

    const password = page.locator('#password');
    await expect(password).toHaveAccessibleName('Password');
    const reveal = page.getByRole('button', { name: 'Show password' });
    await expect(reveal).toHaveAttribute('aria-controls', 'password');
    await expect(reveal.locator('svg.lucide-eye')).toHaveAttribute('aria-hidden', 'true');
    await password.fill('a synthetic value for the visibility check');
    await reveal.press('Enter');
    await expect(password).toHaveAttribute('type', 'text');
    const conceal = page.getByRole('button', { name: 'Hide password' });
    await expect(conceal.locator('svg.lucide-eye-off')).toHaveAttribute('aria-hidden', 'true');
    await conceal.press('Enter');
    await expect(password).toHaveAttribute('type', 'password');
    await expect(password).toHaveValue('a synthetic value for the visibility check');
    await expect(password).toHaveAttribute('autocomplete', 'current-password');
});

for (const path of ['/', '/login', '/register/candidate']) {
    test(`axe checks ${path}`, async ({ page }) => {
        await page.goto(path);
        await expect(page.locator('main h1')).toBeVisible();
        await check(page);
    });
}

for (const [account, path] of [['admin', '/admin'], ['seeker', '/candidate'], ['employer', '/employer']]) {
    test(`axe checks the ${account} workspace`, async ({ page }) => {
        await signIn(page, account, path);
        await expect(page).toHaveURL(path);
        await expect(page.locator('main h1')).toBeVisible();
        await check(page);
    });
}

test('the mobile navigation has no overlap, supports keyboard opening and restores focus', async ({ page }) => {
    await page.setViewportSize({ width: 390, height: 844 });
    await page.goto('/');
    const button = page.getByRole('button', { name: 'Open main menu' });
    await button.focus();
    await page.keyboard.press('Enter');
    const dialog = page.getByRole('dialog', { name: 'Main menu' });
    await expect(dialog).toBeVisible();
    await expect(dialog.getByRole('button', { name: 'Close menu' })).toBeFocused();
    await page.keyboard.press('Escape');
    await expect(dialog).toHaveCount(0);
    await expect(button).toBeFocused();
    expect(await horizontalOverflow(page)).toBe(0);

    const header = page.getByRole('navigation', { name: 'Global' });
    const jobs = header.getByRole('link', { name: 'Find Jobs', exact: true });
    await expect(jobs).toBeVisible();
    await button.click();
    await expect(dialog.getByRole('link', { name: 'Find Jobs', exact: true })).toBeVisible();
    await page.setViewportSize({ width: 1024, height: 900 });
    await expect(dialog).toHaveCount(0);
    await expect(jobs).toBeVisible();
    await expect(header.getByRole('link', { name: 'Home', exact: true })).toBeFocused();
    await page.setViewportSize({ width: 390, height: 844 });
    await expect(jobs).toBeVisible();
    await expect(button).toBeVisible();
});

test('workspaces respect the shared breakpoint and preserve accessible sidebar labels', async ({ page }) => {
    await page.setViewportSize({ width: 1024, height: 900 });
    await signIn(page, 'admin', '/admin');
    const sidebar = page.locator('.admin-sidebar');
    const navigation = sidebar.getByRole('navigation');
    await expect(sidebar).toHaveCSS('width', '260px');
    await page.getByRole('button', { name: /collapse/i }).click();
    await expect(sidebar).toHaveCSS('width', '72px');
    await expect(navigation.getByRole('link', { name: /users/i }).first()).toBeVisible();
    await page.setViewportSize({ width: 1023, height: 900 });
    await expect(sidebar).toBeHidden();
    await page.getByRole('button', { name: 'Open navigation' }).click();
    await expect(sidebar).toHaveAttribute('aria-modal', 'true');
    await expect(page.locator('.admin-body')).toHaveAttribute('inert', '');
    await page.setViewportSize({ width: 1024, height: 900 });
    await expect(sidebar).toBeVisible();
    await expect(sidebar).not.toHaveAttribute('aria-modal');
    await expect(page.locator('.admin-body')).not.toHaveAttribute('inert');
});

test('the mobile employer drawer traps focus, restores it on Escape and follows hiring links', async ({ page }) => {
    await page.setViewportSize({ width: 390, height: 844 });
    await signIn(page, 'employer', '/employer');
    const toggle = page.getByRole('button', { name: 'Open navigation' });
    const drawer = page.getByRole('dialog', { name: 'Employer navigation' });
    await toggle.focus();
    await page.keyboard.press('Enter');
    await expect(drawer).toBeVisible();
    await expect(drawer.getByRole('button', { name: 'Close navigation' })).toBeFocused();
    await page.keyboard.press('Shift+Tab');
    await expect(drawer.getByRole('link', { name: 'Back to public site' })).toBeFocused();
    await page.keyboard.press('Escape');
    await expect(toggle).toBeFocused();
    await toggle.click();
    await drawer.getByRole('link', { name: 'Jobs', exact: true }).click();
    await expect(page).toHaveURL(/\/employer\/jobs$/);
    await expect(drawer).toHaveCount(0);
    await expect(page.locator('main')).toBeFocused();
    expect(await horizontalOverflow(page)).toBe(0);
});
