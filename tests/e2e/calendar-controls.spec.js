import AxeBuilder from '@axe-core/playwright';
import { expect, test } from '@playwright/test';
import { horizontalOverflow, signIn } from './helpers';
import { matchesPage } from './page-address';

const opener = '[data-input-action="select_date"]';
const calendar = page => page.getByRole('dialog').filter({ has: page.locator('.form-calendar') });

test('the publication calendar uses the current tab and returns focus to the date action', async ({ page }) => {
    await page.goto('/changelog?tab=mobile&lang=lt&date=2026-12-14');
    const trigger = page.locator('[data-changelog]').locator(opener);
    await expect(trigger).toHaveAccessibleName('Atverti kalendorių');
    await trigger.press('Enter');
    const dialog = calendar(page);
    await expect(dialog).toBeVisible();
    await expect(dialog.locator('[data-date="2026-12-14"]')).toBeFocused();
    await expect(dialog.locator('[data-date="2026-12-15"]')).toBeDisabled();
    await expect(dialog.locator('[data-calendar-action="next-month"]')).toBeDisabled();
    for (const width of [1440, 390, 320]) {
        await page.setViewportSize({ width, height: 780 });
        await expect(page.locator('.form-calendar')).toBeVisible();
        expect(await horizontalOverflow(page)).toBe(0);
        const fits = await dialog.evaluate(element => [...element.querySelectorAll('.ui-dialog-body, .form-calendar, .ui-calendar')]
            .every(child => child.scrollWidth <= child.clientWidth + 1));
        expect(fits).toBe(true);
    }
    const report = await new AxeBuilder({ page }).include('dialog[open]').withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa']).analyze();
    expect(report.violations.map(({ id, nodes }) => [id, nodes.map(node => node.target)])).toEqual([]);
    await page.keyboard.press('Escape');
    await expect(dialog).toHaveCount(0);
    await expect(trigger).toBeFocused();
    await trigger.click();
    await dialog.locator('[data-date="2026-12-13"]').click();
    await expect(page).toHaveURL(matchesPage(url => url.searchParams.get('date') === '2026-12-13' && url.searchParams.get('tab') === 'mobile'));
    await expect(page.locator('[data-changelog] time').first()).toHaveAttribute('datetime', '2026-12-13');
    await expect(trigger).toBeFocused();
});

test('the employer date range supports keyboard selection across New Year and enforces the opposite endpoint', async ({ page }) => {
    await signIn(page, 'employer', '/employer/analytics');
    const from = page.locator('input[type=date][name=from]').first();
    const to = page.locator('input[type=date][name=to]').first();
    await to.fill('2027-01-03');
    await from.fill('2026-12-31');
    await from.locator('..').locator(opener).click();
    const dialog = calendar(page);
    await expect(dialog.locator('[data-date="2026-12-31"]')).toBeFocused();
    await page.keyboard.press('ArrowRight');
    await expect(dialog.locator('[data-date="2027-01-01"]')).toBeFocused();
    await expect(dialog.locator('[data-date="2027-01-04"]')).toBeDisabled();
    await page.keyboard.press('Enter');
    await expect(dialog).toHaveCount(0);
    await expect(from).toHaveValue('2027-01-01');
    await expect(to).toHaveAttribute('min', '2027-01-01');
    await expect(to).toHaveValue('2027-01-03');
});
