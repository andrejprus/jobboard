import { expect, test } from '@playwright/test';
import { horizontalOverflow, selectInterfaceLanguage, signIn } from './helpers';

async function expectLeadingIcons(rows, { labelsVisible = true } = {}) {
    await expect(rows.first()).toBeVisible();
    await expect.poll(() => rows.evaluateAll((items, checkText) => items.flatMap((item) => {
        const name = item.textContent.trim();
        const icon = item.querySelector('svg[aria-hidden="true"]');
        if (!icon) return [name];
        const bounds = item.getBoundingClientRect();
        const style = getComputedStyle(item);
        const glyph = icon.getBoundingClientRect();
        const start = bounds.left + parseFloat(style.borderLeftWidth) + parseFloat(style.paddingLeft);
        if (!glyph.width || Math.abs(glyph.left - start) > 1) return [name];
        if (!checkText) return [];
        const walker = document.createTreeWalker(item, NodeFilter.SHOW_TEXT);
        let text = walker.nextNode();
        while (text && !text.textContent.trim()) text = walker.nextNode();
        if (!text) return [name];
        const range = document.createRange();
        range.selectNodeContents(text);
        const line = range.getClientRects()[0];
        const besideFirstLine = line && line.top < glyph.bottom && glyph.top < line.bottom
            && Math.abs(line.left - glyph.right - parseFloat(style.columnGap)) <= 1;
        return besideFirstLine ? [] : [name];
    }), labelsVisible)).toEqual([]);
}

async function expectGroupHeadings(sidebar) {
    const headings = sidebar.locator('nav').getByRole('heading', { level: 2 });
    await expectLeadingIcons(headings);
    const measurements = await headings.evaluateAll((items) => items.map((heading) => {
        const style = getComputedStyle(heading);
        const list = heading.nextElementSibling;
        return {
            font: parseFloat(style.fontSize),
            linkFont: parseFloat(getComputedStyle(list.querySelector('a')).fontSize),
            gap: list.getBoundingClientRect().top - heading.getBoundingClientRect().bottom,
            color: style.color,
            linkColor: getComputedStyle(list.querySelector('a:not([aria-current])') ?? list.querySelector('a')).color,
        };
    }));
    for (const { font, linkFont, gap, color, linkColor } of measurements) {
        expect(font).toBeGreaterThan(linkFont);
        expect(gap).toBeGreaterThanOrEqual(8);
        expect(color).not.toEqual(linkColor);
    }
}

for (const [area, account, path] of [
    ['candidate', 'seeker', '/candidate/profile'],
    ['employer', 'employer', '/employer/jobs/new'],
    ['admin', 'admin', '/admin'],
]) {
    test(`${area} vertical menus align icons, labels and group headings`, async ({ page }) => {
        await page.setViewportSize({ width: 1440, height: 900 });
        await signIn(page, account, path);
        const sidebar = page.locator('#' + area + '-sidebar');
        await expectGroupHeadings(sidebar);
        await expectLeadingIcons(sidebar.locator('a[data-item]'));
        await expectLeadingIcons(page.locator('footer nav a'));
        const toggle = page.locator('.workspace-sidebar-toggle');
        await toggle.click();
        await expect(sidebar).toHaveAttribute('data-nav-collapsed', 'true');
        expect(await sidebar.evaluate((element) => element.scrollWidth - element.clientWidth)).toBe(0);
        await expectLeadingIcons(sidebar.locator('a[data-item]'), { labelsVisible: false });
        await expect(sidebar.locator('a[data-item]').first()).toHaveAccessibleName(/\S/);
        await toggle.click();

        if (area === 'employer') await expectLeadingIcons(page.locator('.job-editor-stepper nav button'));
        if (area === 'candidate') {
            await selectInterfaceLanguage(page.getByTestId('interface-language'), 'lt');
            await expect(sidebar.getByRole('heading', { name: 'Profilis ir kandidatūros' })).toBeVisible();
            const groups = page.locator('main nav');
            for (const width of [1440, 390, 320]) {
                await page.setViewportSize({ width, height: 900 });
                await expectLeadingIcons(groups.locator('a'));
                await expectLeadingIcons(page.locator('footer nav a'));
                expect(await horizontalOverflow(page)).toBe(0);
            }
            const education = groups.locator('a[href*="section=education"]');
            await education.focus();
            await page.keyboard.press('Enter');
            await expect(education).toHaveAttribute('aria-current', 'page');
            await expect(groups.locator('[aria-current=page]')).toHaveCount(1);
            await page.locator('[aria-controls="candidate-more-menu"]').click();
            await expectLeadingIcons(page.locator('#candidate-more-menu a'));
            await page.goto('/');
            await page.locator('header button[aria-haspopup="dialog"]').click();
            const publicMenu = page.getByRole('dialog').getByRole('navigation');
            await expect(publicMenu.getByTestId('cabinet-link')).toBeVisible();
            await expectLeadingIcons(publicMenu.locator('a'));
        } else {
            await page.setViewportSize({ width: 390, height: 900 });
            await page.getByTestId(area === 'admin' ? 'drawer-toggle' : 'panel-toggle').click();
            const drawer = page.getByRole('dialog');
            await expectGroupHeadings(drawer);
            await expectLeadingIcons(drawer.locator('nav a'));
        }
    });
}
