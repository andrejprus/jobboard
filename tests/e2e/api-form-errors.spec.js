import { expect, test } from '@playwright/test';
import { signIn, horizontalOverflow } from './helpers';

test('a server validation error identifies the setting and preserves the form', async ({ page }) => {
    await page.setViewportSize({ width: 320, height: 800 });
    await signIn(page, 'admin', '/admin/settings');
    const field = page.getByLabel('Maintenance banner', { exact: true });
    const text = 'Keep this typed announcement';
    const error = 'Use a different maintenance message. ' + 'TechninėsPriežiūrosPranešimas'.repeat(5);
    await field.fill(text);
    let writes = 0;
    await page.route('**/api/v1/admin/settings', (route) => {
        if (route.request().method() !== 'PATCH') return route.continue();
        writes += 1;
        return route.fulfill({
            status: 422,
            contentType: 'application/json',
            body: JSON.stringify({ error: {
                code: 'validation_failed',
                message: 'Review the platform settings.',
                details: { maintenance_banner: [error] },
            } }),
        });
    });
    await page.getByRole('button', { name: 'Save settings', exact: true }).click();
    await expect(field).toHaveAttribute('aria-invalid', 'true');
    await expect(field).toBeFocused();
    await expect(field).toHaveAccessibleDescription(error);
    await expect(page.getByRole('button', { name: error, exact: true })).toBeVisible();
    const errorId = await field.getAttribute('aria-errormessage');
    const message = page.locator(`[id="${errorId}"]`).getByText(error, { exact: true });
    await expect(message).toBeVisible();
    await expect(message).toHaveCSS('font-size', '14px');
    expect(await message.evaluate((element) => element.scrollWidth)).toBeLessThanOrEqual(320);
    expect(await horizontalOverflow(page)).toBe(0);
    await expect(field).toHaveValue(text);
    expect(writes).toBe(1);
});
