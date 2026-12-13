import { expect, test } from '@playwright/test';
import { openInterfaceLanguages, selectInterfaceLanguage } from './helpers';

function mobileLayout(footer) {
    const problems = [];
    const walker = document.createTreeWalker(footer, NodeFilter.SHOW_TEXT);
    let node;
    while ((node = walker.nextNode())) {
        if (!node.textContent.trim() || node.parentElement.closest('.sr-only')) continue;
        const range = document.createRange();
        range.selectNodeContents(node);
        const boxes = Array.from(range.getClientRects());
        if (new Set(boxes.map((box) => Math.round(box.top))).size > 1
            || boxes.some((box) => box.left < -1 || box.right > innerWidth + 1)) {
            problems.push(node.textContent);
        }
    }
    for (const element of footer.querySelectorAll('nav, ul, a, button, span, div, p')) {
        if (element.clientWidth <= 1) continue;
        if (element.scrollWidth > element.clientWidth + 1 || element.scrollHeight > element.clientHeight + 1) {
            problems.push(element.outerHTML.slice(0, 100));
        }
    }

    return problems;
}

test('phone footer shows complete single-line labels and one open group in every active language', async ({ page }) => {
    test.setTimeout(150_000);
    await page.setViewportSize({ width: 320, height: 568 });
    await page.goto('/mobile-app');
    const footer = page.getByRole('contentinfo');
    const languages = footer.getByTestId('footer-language');
    const menu = await openInterfaceLanguages(languages);
    const locales = await menu.getByRole('menuitemradio').evaluateAll((choices) => choices.map((item) => item.dataset.locale));
    await page.keyboard.press('Escape');
    expect(locales.length).toBeGreaterThanOrEqual(12);

    const toggles = footer.getByTestId('footer-group');
    const expanded = footer.locator('[data-test="footer-group"][aria-expanded="true"]');
    await expect(toggles).toHaveCount(3);
    await expect(expanded).toHaveCount(0);
    await expect(footer.locator('a[href="/mobile-app"]')).toBeVisible();
    await expect(footer.locator('a[href="/changelog"]')).toBeVisible();
    for (const locale of locales) {
        await selectInterfaceLanguage(languages, locale);
        await expect(page.locator('html')).toHaveAttribute('lang', locale);
        await page.evaluate(() => document.fonts.ready);
        for (const size of [{ width: 320, height: 568 }, { width: 390, height: 844 }]) {
            await page.setViewportSize(size);
            for (const toggle of await toggles.all()) {
                await toggle.press('Enter');
                await expect(toggle).toHaveAttribute('aria-expanded', 'true');
                await expect(expanded).toHaveCount(1);
                const id = await toggle.getAttribute('aria-controls');
                await expect(footer.locator(`[id="${id}"]`).getByRole('link').first()).toBeVisible();
                await expect(footer.locator('.footer-app-link')).toBeVisible();
                expect(await footer.evaluate(mobileLayout), locale + ' at ' + size.width).toEqual([]);
            }
        }
    }
    await expanded.press('Space');
    await expect(expanded).toHaveCount(0);
    await page.setViewportSize({ width: 768, height: 900 });
    await expect(toggles.first()).toBeHidden();
    for (const link of await footer.locator('nav a').all()) await expect(link).toBeVisible();
});

test('footer navigation uses both edges of the shared container', async ({ page }) => {
    await page.goto('/mobile-app');
    const directory = page.locator('.site-footer .footer-directory');
    await expect(directory.locator('a[href="/"]')).toHaveCount(0);
    for (const width of [320, 390, 639, 640, 768, 1024, 1440]) {
        await page.setViewportSize({ width, height: 900 });
        const app = directory.locator('.footer-app-link');
        await expect(app).toHaveAttribute('href', '/mobile-app');
        await expect(app.locator('.ui-icon')).toHaveCount(1);
        await expect(directory.locator('.footer-app-illustration')).toBeVisible({ visible: width >= 640 });
        const gaps = await directory.evaluate((el) => {
            const box = el.getBoundingClientRect();
            const style = getComputedStyle(el);
            const nav = el.querySelector('nav').getBoundingClientRect();
            const first = el.querySelector('.footer-group').getBoundingClientRect();
            const app = el.querySelector('.footer-app-panel').getBoundingClientRect();
            return [nav.left - box.left - parseFloat(style.paddingLeft), box.right - nav.right - parseFloat(style.paddingRight),
                first.left - nav.left, nav.right - app.right];
        });
        expect(gaps.every((gap) => Math.abs(gap) < 1)).toBe(true);
    }
});
