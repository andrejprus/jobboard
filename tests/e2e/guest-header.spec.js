import { expect, test } from '@playwright/test';
import { horizontalOverflow, openInterfaceLanguages, selectInterfaceLanguage } from './helpers';

test('guest controls and navigation occupy separate rows without clipping in every language', async ({ page }, testInfo) => {
    test.setTimeout(120_000);
    const errors = [];
    page.on('pageerror', (error) => errors.push(error.message));
    await page.goto('/about');
    const header = page.getByTestId('site-header');
    const flag = header.getByTestId('interface-language');
    const menu = await openInterfaceLanguages(flag);
    const locales = await menu.getByRole('menuitemradio').evaluateAll((items) => items.map((item) => item.dataset.locale));
    await page.keyboard.press('Escape');
    expect(locales.length).toBeGreaterThan(1);
    for (const locale of locales) {
        await selectInterfaceLanguage(flag, locale);
        await expect(flag).toHaveAttribute('data-locale', locale);
        await expect(page.locator('html')).toHaveAttribute('lang', locale);
        for (const width of [1440, 1024, 768, 640, 520, 390, 320]) {
            await page.setViewportSize({ width, height: 900 });
            await expect(header.locator('.public-navigation-bar a[href="/login"]')).toBeVisible();
            await expect(header.locator('.public-navigation-bar a[href="/register"]')).toBeVisible();
            await expect(header.locator('[aria-haspopup="dialog"]')).toHaveCount(width < 1024 ? 1 : 0);
            await expect.poll(() => header.evaluate((element) => {
                const bar = element.querySelector('.public-navigation-bar');
                const top = [...bar.querySelectorAll('a, [data-test="interface-language"]')].map((item) => item.getBoundingClientRect());
                const links = [...element.querySelectorAll('.public-navigation-link')].filter((item) => item.offsetWidth);
                const labels = [...element.querySelectorAll('a span')].filter((item) => item.offsetWidth > 1);
                return {
                    aligned: top.length === 4 && top.every((box, i) => box.height >= 44 && box.width >= 44
                        && Math.abs(box.top + box.height / 2 - top[0].top - top[0].height / 2) < 2
                        && (!i || box.left >= top[i - 1].right)),
                    edges: Math.abs(top[0].left - bar.getBoundingClientRect().left) <= 1
                        && Math.abs(top.at(-1).right - bar.getBoundingClientRect().right) <= 1,
                    menu: links.length > 0 && links.every((link) => link.getBoundingClientRect().top >= bar.getBoundingClientRect().bottom - 1),
                    clipped: labels.filter((item) => item.scrollWidth > item.clientWidth + 1).map((item) => item.innerText),
                };
            }), { message: locale + ' at ' + width }).toEqual({ aligned: true, edges: true, menu: true, clipped: [] });
            expect(await horizontalOverflow(page)).toBe(0);
            if (locale === 'lt' && [1440, 768, 320].includes(width)) {
                await header.screenshot({ path: testInfo.outputPath('guest-' + width + '.png') });
            }
        }
    }
    const trigger = header.locator('[aria-haspopup="dialog"]');
    await trigger.press('Enter');
    const drawer = page.getByRole('dialog');
    await expect(drawer).toBeVisible();
    await expect(drawer.locator('a[href="/jobs"]')).toBeVisible();
    await page.keyboard.press('Escape');
    await expect(trigger).toBeFocused();
    expect(errors).toEqual([]);
});

test('resizing transfers focus from a removed guest link to the menu', async ({ page }) => {
    await page.setViewportSize({ width: 768, height: 900 });
    await page.goto('/about?lang=en');
    const header = page.getByTestId('site-header');
    const third = header.locator('.public-navigation-link').nth(2);
    await expect(third).toBeVisible();
    await third.focus();
    await expect(third).toBeFocused();
    await page.setViewportSize({ width: 390, height: 844 });
    const trigger = header.locator('[aria-haspopup="dialog"]');
    await expect(trigger).toBeFocused();
    await page.setViewportSize({ width: 1440, height: 900 });
    await expect(header.locator('.public-navigation-link').first()).toBeFocused();
});
