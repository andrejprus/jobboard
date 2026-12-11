import AxeBuilder from '@axe-core/playwright';
import { expect, test } from '@playwright/test';
import { signIn, horizontalOverflow, selectInterfaceLanguage } from './helpers';

async function expectIconBesideText(control, labelSelector) {
    await expect(control).toBeVisible();
    const positions = await control.evaluate((element, selector) => {
        const icon = element.querySelector('svg').getBoundingClientRect();
        const label = selector ? element.querySelector(selector) : element;
        const walker = document.createTreeWalker(label, NodeFilter.SHOW_TEXT);
        let text = walker.nextNode();
        while (text && !text.textContent.trim()) text = walker.nextNode();
        const range = document.createRange();
        range.selectNodeContents(text);
        const firstLine = range.getClientRects()[0];
        return {
            beside: firstLine.left >= icon.right - 1 || firstLine.right <= icon.left + 1,
            sameRow: firstLine.top < icon.bottom && firstLine.bottom > icon.top,
        };
    }, labelSelector);
    expect(positions).toEqual({ beside: true, sameRow: true });
}

test('icons stay beside the first line of labels in registration and the mobile cabinet', async ({ page }) => {
    await page.setViewportSize({ width: 320, height: 800 });
    await page.goto('/register');
    const main = page.getByRole('main');
    await expectIconBesideText(main.locator('header').filter({ has: page.getByRole('heading', { level: 1 }) }), 'h1');
    for (const audience of ['candidate', 'employer']) {
        await expectIconBesideText(main.locator(`a[href="/register/${audience}"]`), '.font-semibold');
    }

    await signIn(page, 'seeker', '/candidate');
    const dock = page.getByTestId('bottom-bar');
    await expect(dock.locator('a[data-item]')).toHaveCount(4);
    await expectIconBesideText(dock.getByRole('button', { name: 'More', exact: true }));
    await selectInterfaceLanguage(page.getByTestId('interface-language'), 'lt');
    await expect(page.locator('html')).toHaveAttribute('lang', 'lt');

    for (const width of [320, 680]) {
        await page.setViewportSize({ width, height: 800 });
        for (const link of await dock.locator('a[data-item]').all()) {
            await expectIconBesideText(link, '.leading-tight');
            expect((await link.boundingBox()).height).toBeGreaterThanOrEqual(44);
        }
        const clearance = await page.locator('.candidate-shell .workspace-columns').evaluate((element) => parseFloat(getComputedStyle(element).paddingBottom));
        expect((await dock.boundingBox()).height).toBeLessThanOrEqual(clearance);
        expect(await horizontalOverflow(page)).toBe(0);
    }

    const more = dock.getByRole('button', { name: 'Daugiau', exact: true });
    await more.focus();
    await page.keyboard.press('Enter');
    await expect(more).toHaveAttribute('aria-expanded', 'true');
    await page.keyboard.press('Escape');
    await expect(more).toHaveAttribute('aria-expanded', 'false');
    await expect(more).toBeFocused();

    await page.setViewportSize({ width: 767, height: 800 });
    await expect(dock).toBeVisible();
    await expect(page.locator('#candidate-sidebar')).toBeHidden();
    await page.setViewportSize({ width: 768, height: 800 });
    await expect(dock).toBeHidden();
    await expect(page.locator('#candidate-sidebar')).toBeVisible();
    expect(await horizontalOverflow(page)).toBe(0);
});

for (const [cabinet, account, routes] of [
    ['candidate', 'seeker', ['/candidate', '/candidate/settings']],
    ['employer', 'employer', ['/employer', '/employer/alerts']],
    ['admin', 'admin', ['/admin', '/admin/contact-messages']],
]) {
    test(`${cabinet} workspace spans the window and aligns its content with the toolbar`, async ({ page }) => {
        await signIn(page, account, routes[0]);

        for (const width of [1728, 390]) {
            await page.setViewportSize({ width, height: 900 });
            for (const route of routes) {
                await page.goto(route);
                await expect(page.getByRole('main').getByRole('heading', { level: 1 })).toBeVisible();
                const sides = await page.evaluate(() => {
                    const rightEdge = (element) => element.getBoundingClientRect().right - parseFloat(getComputedStyle(element).paddingRight);
                    const bar = document.querySelector('.workspace-topbar');
                    const main = document.querySelector('main');
                    const sidebar = document.querySelector('.workspace-sidebar');
                    const content = document.querySelector('.workspace-content').getBoundingClientRect();
                    return { bar: rightEdge(bar), main: rightEdge(main),
                        contentLeft: content.left, contentRight: content.right,
                        sidebarLeft: sidebar.getBoundingClientRect().left,
                        sidebarRight: sidebar.getBoundingClientRect().right,
                        viewport: document.documentElement.clientWidth,
                        overflow: document.documentElement.scrollWidth > document.documentElement.clientWidth };
                });
                expect(sides.main).toBeCloseTo(sides.bar, 0);
                expect(sides.contentRight).toBeCloseTo(sides.viewport, 0);
                expect(sides.contentLeft).toBeCloseTo(width > 1000 ? sides.sidebarRight : 0, 0);
                if (width > 1000) expect(sides.sidebarLeft).toBeCloseTo(0, 0);
                expect(sides.overflow).toBe(false);
            }
        }

        await page.setViewportSize({ width: 1920, height: 900 });
        const sidebar = page.locator(`#${cabinet}-sidebar`);
        const toggle = page.locator('.workspace-sidebar-toggle');
        if (await toggle.getAttribute('aria-expanded') === 'false') await toggle.click();
        await expect(sidebar).toHaveCSS('width', '260px');
        const current = sidebar.locator('a[aria-current="page"]');
        await expect(current).toHaveAccessibleName(/\S/u);
        await toggle.press('Enter');
        await expect(toggle).toHaveAttribute('aria-expanded', 'false');
        await expect(sidebar).toHaveCSS('width', '72px');
        await expect(current).toHaveAccessibleName(/\S/u);
        await toggle.press('Enter');
        await expect(sidebar).toHaveCSS('width', '260px');
    });
}

test('public footer links reach help and published legal documents on a phone', async ({ page }) => {
    await page.setViewportSize({ width: 320, height: 800 });
    await page.route('**/api/v1/public/content/privacy?*', (route) => route.fulfill({ json: { data: {
        title: 'Published privacy fixture', body: 'The current published privacy document.',
    } } }));
    await page.goto('/jobs');
    const header = page.getByTestId('site-header');
    const language = header.getByTestId('interface-language');
    const menu = header.getByRole('button', { name: 'Open main menu', exact: true });
    await expect(language).toHaveAccessibleName(/English/u);
    await expect(menu).toBeVisible();
    const languageBox = await language.boundingBox();
    const menuBox = await menu.boundingBox();
    expect(languageBox.height).toBeGreaterThanOrEqual(44);
    expect(Math.abs(languageBox.y + languageBox.height / 2 - menuBox.y - menuBox.height / 2)).toBeLessThan(3);
    await expect(page.getByTestId('skip-link')).toBeAttached();
    await page.keyboard.press('Tab');
    await expect(page.getByTestId('skip-link')).toBeFocused();
    await page.keyboard.press('Enter');
    await expect(page.getByRole('main')).toBeFocused();
    await expect(page).toHaveURL(/\/jobs$/);
    const footer = page.getByRole('contentinfo');
    const footerLanguage = footer.getByTestId('footer-language');
    await expect(footerLanguage).toBeVisible();
    await selectInterfaceLanguage(footerLanguage, 'ru');
    await expect(page.getByTestId('interface-language')).toHaveAttribute('data-locale', 'ru');
    await expect(footerLanguage).not.toHaveAttribute('aria-busy', 'true');
    await selectInterfaceLanguage(footerLanguage, 'en');
    await expect(page.getByTestId('interface-language')).toHaveAttribute('data-locale', 'en');
    await expect(footerLanguage).not.toHaveAttribute('aria-busy', 'true');
    await footer.getByRole('link', { name: 'Privacy policy' }).click();
    await expect(page.getByRole('main').getByRole('heading', { name: 'Published privacy fixture' })).toBeVisible();
    await expect(page.getByRole('main')).toContainText('The current published privacy document.');
    await expect(footer.getByRole('link', { name: 'Terms of use' })).toHaveAttribute('href', '/terms');
    await footer.getByRole('link', { name: 'Frequently asked questions' }).click();
    await expect(page).toHaveURL(/\/faq$/);
    await expect(page.locator('#faq-title')).toBeInViewport();
    await expect(page.locator('#faq-title')).toBeFocused();
    await expect(footer.getByRole('link', { name: 'Frequently asked questions' })).toHaveAttribute('aria-current', 'page');
    expect(await horizontalOverflow(page)).toBe(0);
});

test('employer can use the public account menu and open the company candidate search', async ({ page }) => {
    await page.setViewportSize({ width: 1280, height: 800 });
    await signIn(page, 'employer', '/jobs');
    const header = page.getByRole('banner');
    await expect(header.getByRole('link', { name: /unread messages/i })).toBeVisible();
    await expect(header.getByRole('link', { name: /unread notifications/i })).toBeVisible();
    const account = header.getByRole('button', { name: /Account menu$/ });
    await account.press('ArrowDown');
    const menu = header.getByRole('menu');
    await expect(menu.getByRole('menuitem', { name: 'Profile settings' })).toBeFocused();
    const audit = await new AxeBuilder({ page }).include('header')
        .withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa']).analyze();
    expect(audit.violations.map(({ id, nodes }) => ({ id, targets: nodes.map(({ target }) => target) }))).toEqual([]);
    await page.keyboard.press('Escape');
    await expect(account).toBeFocused();
    await header.getByRole('link', { name: 'Candidate search', exact: true }).click();
    await expect(page).toHaveURL(/\/employer\/candidate-search/);
    await page.getByRole('button', { name: /collapse/i }).click();
    const search = page.getByTestId('employer-sidebar').getByRole('link', { name: 'Candidate search', exact: true });
    await expect(search).toHaveAttribute('title', 'Candidate search');
    await expect(search).toHaveAttribute('aria-current', 'page');

    await page.setViewportSize({ width: 320, height: 800 });
    await page.goto('/jobs');
    await page.getByRole('button', { name: 'Open main menu' }).click();
    const drawer = page.getByRole('dialog', { name: 'Main menu' });
    await expect(drawer.getByRole('link', { name: 'Candidate search', exact: true })).toBeVisible();
    await page.keyboard.press('Escape');
    await expect(page.getByRole('button', { name: 'Open main menu' })).toBeFocused();
    expect(await horizontalOverflow(page)).toBe(0);
});

for (const account of ['seeker', 'employer', 'admin']) {
    test(`public header keeps aligned controls after ${account} signs in`, async ({ page }) => {
        await signIn(page, account, '/');
        const header = page.getByTestId('site-header');
        await selectInterfaceLanguage(header.getByTestId('interface-language'), 'ru');
        for (const width of [320, 390, 768, 1024, 1280, 1440]) {
            await page.setViewportSize({ width, height: 900 });
            const menu = header.getByRole('button', { name: /./ }).and(header.locator('[aria-haspopup="dialog"]'));
            if (width < 1024) await expect(menu).toBeVisible();
            else await expect(header.locator('.public-navigation-link').first()).toBeVisible();
            const groups = await header.evaluate((element) => {
                const bar = element.querySelector('.public-navigation-bar');
                const centers = (controls) => [...controls].map((node) => node.getBoundingClientRect())
                    .filter((box) => box.width && box.height).map((box) => box.top + box.height / 2);
                const name = bar.querySelector('a span');
                return {
                    toolbar: centers(bar.querySelectorAll('a, button, select')),
                    links: centers(element.querySelectorAll('.public-navigation-link')),
                    brandClipped: name.scrollWidth > name.clientWidth + 1,
                };
            });
            expect(groups.brandClipped, String(width)).toBe(false);
            expect(Math.max(...groups.toolbar) - Math.min(...groups.toolbar)).toBeLessThan(2);
            if (width < 1024) expect(groups.links).toHaveLength(0);
            else {
                expect(Math.max(...groups.links) - Math.min(...groups.links)).toBeLessThan(2);
                expect(groups.links[0]).toBeGreaterThan(Math.max(...groups.toolbar));
            }
            expect(await horizontalOverflow(page)).toBe(0);
        }
    });
}
