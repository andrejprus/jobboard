import { geographyCountries } from '../../resources/js/generated/apiRoutes';
import { fixtures, mount } from './fixtures';
import { expect, test } from '@playwright/test';

const overlays = {
    'commands': ['Search workspace', 'dialog'],
    'confirmation': ['Delete vacancy', 'alertdialog'],
    'drawer': ['Open candidate details', 'dialog'],
    'dropdown': ['Vacancy actions', 'menu'],
    'modal': ['View interview details', 'dialog'],
    'popover': ['Salary details', null],
    'sheet': ['View interview invitation', 'dialog'],
    'tooltip': ['About recruiter notes', 'tooltip'],
};

for (const direction of ['ltr', 'rtl']) for (const extension of [30, 50, 100]) {
    test(`components fit 320px with ${extension}% longer ${direction} labels`, async ({ page }) => {
        test.setTimeout(180_000);
        await page.setViewportSize({ width: 320, height: 640 });
        await page.route((url) => url.pathname.endsWith(geographyCountries()), (route) => route.fulfill({
            json: { data: [{ code: 'LT', name: 'Lithuania' }], meta: { last_page: 1 } },
        }));

        let expanded = 0;
        const overflow = [];
        for (const id of Object.keys(fixtures)) {
            await mount(page, id);
            await expect(page.locator('#fixture > section > *').first(), `Component ${id} renders`).toBeAttached();
            await page.locator('html').evaluate((root, dir) => {
                root.dir = dir;
                root.lang = dir === 'rtl' ? 'ar' : 'en';
            }, direction);
            if (overlays[id]) {
                const [name, role] = overlays[id];
                const trigger = page.getByRole('button', { name, exact: true });
                if (role === 'tooltip') await trigger.focus();
                else await trigger.click();
                await expect(role ? page.getByRole(role) : page.locator('.ui-popover')).toBeVisible();
            }
            const result = await page.evaluate(async ({ dir, extraPercent }) => {
                await document.fonts.ready;
                const textRoot = document.querySelector('#fixture');
                const portals = [...document.querySelectorAll('[role=dialog], [role=alertdialog]')]
                    .filter((element) => !textRoot.contains(element));
                const expand = (value) => {
                    const words = value.trim().match(/\p{L}[\p{L}\p{M}]*/gu);
                    if (!words?.length) return value;
                    const phrase = dir === 'rtl' ? 'إعدادات عملية التوظيف' : 'Options for this workspace';
                    const target = Math.ceil([...value.trim()].length * extraPercent / 100);
                    let suffix = ` ${phrase}`;
                    while ([...suffix].length < target) suffix += ` ${phrase}`;
                    suffix = [...suffix].slice(0, target).join('');
                    if (!suffix.trim()) suffix = ' ' + [...phrase][0];
                    else if (suffix.endsWith(' ')) suffix += [...phrase][0];
                    return value.replace(/\s*$/u, (space) => suffix + space);
                };
                let count = 0;
                for (const root of [textRoot, ...portals]) {
                    const walker = document.createTreeWalker(root, NodeFilter.SHOW_TEXT);
                    for (let node = walker.nextNode(); node; node = walker.nextNode()) {
                        if (node.parentElement.closest('script, style, svg, [aria-hidden=true]')) continue;
                        const padded = expand(node.data);
                        if (padded === node.data) continue;
                        const length = [...node.data.trim()].length;
                        const minimum = length + Math.ceil(length * extraPercent / 100);
                        if ([...padded.trim()].length < minimum) {
                            throw new Error(`Text expansion is below ${extraPercent}%.`);
                        }
                        node.data = padded;
                        count++;
                    }
                    for (const control of root.querySelectorAll('[aria-label], [placeholder], [title]')) {
                        for (const attr of ['aria-label', 'placeholder', 'title']) {
                            if (control.hasAttribute(attr)) control.setAttribute(attr, expand(control.getAttribute(attr)));
                        }
                    }
                }
                await document.fonts.ready;
                const { scrollWidth, clientWidth } = document.documentElement;
                return { count, overflow: scrollWidth - clientWidth };
            }, { dir: direction, extraPercent: extension });
            expanded += result.count;
            if (result.overflow > 0) overflow.push({ component: id, pixels: result.overflow });
        }

        expect(expanded).toBeGreaterThan(0);
        expect(overflow).toEqual([]);
    });
}

test('calendar arrow keys follow the visible RTL column order', async ({ page }) => {
    await mount(page, 'calendar');
    const monday = page.locator('.ui-calendar-day[data-date="2026-05-18"]');
    await expect(monday).toBeVisible();
    await page.locator('html').evaluate((root) => { root.dir = 'rtl'; });
    await monday.focus();
    await page.keyboard.press('ArrowLeft');
    await expect(page.locator('.ui-calendar-day[data-date="2026-05-19"]')).toBeFocused();
    await page.keyboard.press('ArrowRight');
    await expect(monday).toBeFocused();
});
