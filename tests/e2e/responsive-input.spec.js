import { expect, test } from '@playwright/test';
import { signIn } from './helpers';

test.use({ hasTouch: true, viewport: { width: 390, height: 740 } });

test('touch filters remain usable when the on-screen keyboard reduces the visual viewport', async ({ page }) => {
    await page.goto('/jobs?q=Platform%20Engineer%20E2E');
    await expect(page.locator('meta[name=viewport]')).toHaveAttribute('content', /viewport-fit=cover/);
    await page.addStyleTag({ content: ':root { --ui-safe-inline: 24px; --ui-safe-top: 12px; --ui-safe-bottom: 16px; }' });
    const trigger = page.getByRole('button', { name: 'Search filters', exact: true });
    const target = await trigger.boundingBox();
    expect(target.height).toBeGreaterThanOrEqual(44);
    await trigger.tap();
    const drawer = page.getByRole('dialog', { name: 'Search filters' });
    await expect(drawer).toBeVisible();
    const bounds = await drawer.boundingBox();
    expect(bounds.x + bounds.width).toBeLessThanOrEqual(390 - 24);
    await drawer.getByRole('button', { name: 'Vacancy details', exact: true }).tap();
    const company = drawer.locator('input#job-search-company');
    await company.fill('Platform');
    await page.evaluate(() => {
        const viewport = window.visualViewport;
        Object.defineProperty(viewport, 'height', { configurable: true, value: 340 });
        viewport.dispatchEvent(new Event('resize'));
    });
    await expect(page.locator('html')).toHaveAttribute('data-keyboard-open', 'true');
    await expect.poll(async () => (await drawer.boundingBox()).height).toBeLessThanOrEqual(340);
    await expect(company).toBeFocused();
    await expect(company).toHaveValue('Platform');
    const apply = drawer.getByRole('button', { name: 'Apply filters', exact: true });
    await expect(apply).toBeInViewport();
    await page.keyboard.press('Escape');
    if (await drawer.isVisible()) await page.keyboard.press('Escape');
    await expect(drawer).toBeHidden();
    await expect(trigger).toBeFocused();
    await expect(page.locator('html')).not.toHaveAttribute('data-keyboard-open', 'true');
});

test('the employer keeps an explicit view and can scroll the full table using the keyboard', async ({ page, browserName }) => {
    await signIn(page, 'employer', '/employer/jobs');
    const cards = page.getByRole('button', { name: 'Cards', exact: true });
    const table = page.getByRole('button', { name: 'Table', exact: true });
    await expect(cards).toHaveAttribute('aria-pressed', 'true');
    await table.tap();
    const scrollRegion = page.getByTestId('data-table').getByRole('region').first();
    await expect(scrollRegion).toHaveAttribute('tabindex', '0');
    await scrollRegion.focus();
    await page.keyboard.press('ArrowRight');
    await expect.poll(() => scrollRegion.evaluate((element) => element.scrollLeft)).toBeGreaterThan(0);
    if (browserName === 'webkit') await page.keyboard.press('ArrowLeft');
    else {
        await scrollRegion.hover();
        await page.mouse.wheel(-320, 0);
    }
    await expect.poll(() => scrollRegion.evaluate((element) => element.scrollLeft)).toBe(0);
    await page.setViewportSize({ width: 1024, height: 740 });
    await expect(table).toHaveAttribute('aria-pressed', 'true');
    await page.setViewportSize({ width: 360, height: 600 });
    await expect(table).toHaveAttribute('aria-pressed', 'true');
});
