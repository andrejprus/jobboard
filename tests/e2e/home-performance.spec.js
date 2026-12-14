import { expect, test } from '@playwright/test';
import { horizontalOverflow } from './helpers';

const links = 'main a.ui-button:is([data-variant=ghost],[data-variant=secondary],[data-variant=outline])';

async function verifyPlainLinks(page) {
    const visible = page.locator(links).filter({ visible: true });
    await expect(visible.first()).toBeVisible();
    expect(await visible.evaluateAll(nodes => nodes.every(node => {
        const style = getComputedStyle(node);
        return style.backgroundColor === 'rgba(0, 0, 0, 0)' && style.boxShadow === 'none'
            && (style.borderTopWidth === '0px' || style.borderTopColor === 'rgba(0, 0, 0, 0)');
    }))).toBe(true);
    expect(await horizontalOverflow(page)).toBeLessThanOrEqual(1);
}

test('the first overview loads from HTML only and secondary navigation stays plain', async ({ page }) => {
    const requests = [];
    page.on('request', request => {
        if (new URL(request.url()).pathname === '/api/v1/public/home') requests.push(request.method());
    });
    for (const locale of ['en', 'lt', 'ru']) {
        const response = await page.goto('/_/lang/' + locale);
        expect(response.ok()).toBe(true);
        expect(await response.text()).toContain('id="initial-home"');
        await expect(page.locator('#app[data-v-app] .home-quick-link').first()).toBeVisible();
        await expect(page.locator('#initial-home')).toHaveCount(0);
        await verifyPlainLinks(page);
        expect(requests).toEqual([]);
    }
    const link = page.locator(links).filter({ visible: true }).first();
    await page.keyboard.press('Tab');
    await link.focus();
    await expect(link).toBeFocused();
    await expect(link).not.toHaveCSS('outline-style', 'none');
    const submit = page.getByTestId('home-submit-search');
    await expect(submit).not.toHaveCSS('background-color', 'rgba(0, 0, 0, 0)');
});

test.describe('server navigation', () => {
    test.use({ javaScriptEnabled: false });
    test('server links share the same presentation and work without Vue', async ({ page }) => {
        await page.goto('/');
        await verifyPlainLinks(page);
        const first = page.locator('main a.home-quick-link').first();
        const href = await first.getAttribute('href');
        await first.click();
        await expect(page).toHaveURL(new URL(href, page.url()).href);
    });
});
