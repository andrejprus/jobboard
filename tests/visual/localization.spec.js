import { expect, test } from '@playwright/test';

const overlays = {
    'ui-command-palette--default': ['Search workspace', 'dialog'],
    'ui-confirm-dialog--default': ['Delete vacancy', 'alertdialog'],
    'ui-drawer--default': ['Open candidate details', 'dialog'],
    'ui-dropdown--default': ['Vacancy actions', 'menu'],
    'ui-modal--default': ['View interview details', 'dialog'],
    'ui-popover--default': ['Salary details', null],
    'ui-sheet--default': ['View interview invitation', 'dialog'],
    'ui-tooltip--default': ['About recruiter notes', 'tooltip'],
};

for (const direction of ['ltr', 'rtl']) for (const extension of [30, 50, 100]) {
    test(`component stories fit 320px with ${extension}% longer ${direction} labels`, async ({ page, request }) => {
        test.setTimeout(180_000);
        await page.setViewportSize({ width: 320, height: 640 });
        const response = await request.get('/index.json');
        expect(response.ok()).toBe(true);
        const index = await response.json();
        const components = new Map();
        for (const story of Object.values(index.entries).filter(({ type }) => type === 'story')) {
            if (!components.has(story.title) || story.name === 'Default') components.set(story.title, story);
        }
        expect(components.size).toBeGreaterThan(0);

        let expanded = 0;
        const overflow = [];
        for (const { id, title } of components.values()) {
            await page.goto(`/iframe.html?id=${id}&viewMode=story`);
            await expect(page.locator('#storybook-root > *').first(), `Story ${id} renders`).toBeAttached();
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
                const textRoot = document.querySelector('#storybook-root');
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
                            throw new Error(`Story text expansion is below ${extraPercent}%.`);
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
            if (result.overflow > 0) overflow.push({ title, pixels: result.overflow });
        }

        expect(expanded).toBeGreaterThan(0);
        expect(overflow).toEqual([]);
    });
}

test('calendar arrow keys follow the visible RTL column order', async ({ page }) => {
    await page.goto('/iframe.html?id=ui-calendar--default&viewMode=story');
    const monday = page.locator('.ui-calendar-day[data-date="2026-05-18"]');
    await expect(monday).toBeVisible();
    await page.locator('html').evaluate((root) => { root.dir = 'rtl'; });
    await monday.focus();
    await page.keyboard.press('ArrowLeft');
    await expect(page.locator('.ui-calendar-day[data-date="2026-05-19"]')).toBeFocused();
    await page.keyboard.press('ArrowRight');
    await expect(monday).toBeFocused();
});
